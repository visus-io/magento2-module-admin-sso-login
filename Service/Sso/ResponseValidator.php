<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DateTimeImmutable;
use DateTimeZone;
use DOMElement;
use Visus\AdminSsoLogin\Api\AssertionRegistryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass;
use Visus\AdminSsoLogin\Saml\Assertion\ConfirmationMethod;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Saml\Assertion\SubjectConfirmationData;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Saml\Protocol\StatusCode;
use Visus\AdminSsoLogin\Saml\Protocol\StatusCodeValue;
use Visus\AdminSsoLogin\Saml\Signature\SignatureException;
use Visus\AdminSsoLogin\Saml\Signature\Verifier;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

/**
 * Checks a SAML response against the request that it answers, by the rules of the Web Browser SSO profile.
 *
 * The validator accepts one signed assertion. The assertion can be encrypted, and must be when the provider requires
 * it. The validator verifies the signature of the response before it decrypts, so a signed response protects the
 * ciphertext. Then the decrypted assertion passes the same checks as an unencrypted one, its signature included. The
 * assertion must have a bearer confirmation, a NameID of a supported format, and an authentication context that
 * satisfies the requested context. The validator records the assertion last, so a second use of the same assertion
 * fails.
 */
readonly class ResponseValidator
{
    public const int CLOCK_SKEW = 180;

    private const string VERSION = '2.0';

    /**
     * @param Verifier $verifier
     * @param Endpoints $endpoints
     * @param Settings $settings
     * @param AssertionRegistryInterface $assertionRegistry
     * @param AssertionDecryptor $assertionDecryptor
     */
    public function __construct(
        private Verifier $verifier,
        private Endpoints $endpoints,
        private Settings $settings,
        private AssertionRegistryInterface $assertionRegistry,
        private AssertionDecryptor $assertionDecryptor
    ) {
    }

    /**
     * Check a response, and get its assertion.
     *
     * @param ParsedResponse $parsed
     * @param ProviderInterface $provider
     * @param AuthnRequestInterface $request
     * @throws LoginException
     */
    public function validate(
        ParsedResponse $parsed,
        ProviderInterface $provider,
        AuthnRequestInterface $request
    ): Assertion {
        $response = $parsed->response;
        $settings = $this->settings->normalize($provider->getSettings());
        $acsUrl = $this->endpoints->getAcsUrl($provider);
        $idpEntityId = (string)$provider->getIdpEntityId();
        $requestId = (string)$request->getRequestId();
        $now = new DateTimeImmutable();

        if ($response->version !== self::VERSION) {
            throw new LoginException('The response is not a SAML 2.0 response.');
        }

        if ($response->destination !== null && $response->destination !== $acsUrl) {
            throw new LoginException('The response is for another destination: ' . $response->destination);
        }

        if ($response->inResponseTo !== $requestId) {
            throw new LoginException('The response does not answer the request.');
        }

        if ($response->issuer !== null && $response->issuer->value !== $idpEntityId) {
            throw new LoginException('The response comes from another issuer: ' . $response->issuer->value);
        }

        if ($response->status->statusCode->value !== StatusCodeValue::Success->value) {
            throw new LoginException($this->describeStatus($response->status->statusCode, $response->status->message));
        }

        $isResponseSigned = $this->verifier->isSigned($parsed->element);
        if ($settings[Settings::WANT_RESPONSE_SIGNED] && !$isResponseSigned) {
            throw new LoginException('The response is not signed.');
        }

        if ($isResponseSigned) {
            $this->verify($parsed->element, $provider, 'response');
        }

        $encryptedElements = $parsed->encryptedAssertionElements;
        if (count($response->assertions) + count($encryptedElements) !== 1) {
            throw new LoginException('The response must contain exactly one assertion.');
        }

        if ($encryptedElements !== []) {
            $decrypted = $this->assertionDecryptor->decrypt($encryptedElements[0]);
            $assertion = $decrypted->assertion;
            $assertionElement = $decrypted->element;
        } elseif ($settings[Settings::WANT_ASSERTIONS_ENCRYPTED]) {
            throw new LoginException('The assertion is not encrypted.');
        } else {
            $assertion = $response->assertions[0];
            $assertionElement = $parsed->assertionElements[0];
        }

        $isAssertionSigned = $this->verifier->isSigned($assertionElement);
        if (($settings[Settings::WANT_ASSERTIONS_SIGNED] || !$isResponseSigned) && !$isAssertionSigned) {
            throw new LoginException('The assertion is not signed.');
        }

        if ($isAssertionSigned) {
            $this->verify($assertionElement, $provider, 'assertion');
        }

        if ($assertion->version !== self::VERSION) {
            throw new LoginException('The assertion is not a SAML 2.0 assertion.');
        }

        if ($assertion->issuer->value !== $idpEntityId) {
            throw new LoginException('The assertion comes from another issuer: ' . $assertion->issuer->value);
        }

        if ($assertion->subject?->nameId === null || $assertion->subject->nameId->value === '') {
            throw new LoginException('The assertion has no NameID, or its NameID is encrypted.');
        }

        $nameIdFormat = (string)$assertion->subject->nameId->format;
        if (NameIdFormat::tryFrom($nameIdFormat)?->isSupported() === false) {
            throw new LoginException(
                'The module does not support the NameID format of the assertion: ' . $nameIdFormat
            );
        }

        $confirmation = $this->findBearerConfirmation($assertion, $acsUrl, $requestId, $now);
        $this->checkConditions($assertion, $this->endpoints->getEntityId($provider), $now);

        if ($assertion->authnStatements === []) {
            throw new LoginException('The assertion has no authentication statement.');
        }

        $this->checkAuthnContext($assertion, $settings);

        $expiresAt = $confirmation->notOnOrAfter->setTimezone(new DateTimeZone('UTC'))
            ->modify('+' . self::CLOCK_SKEW . ' seconds');
        if (!$this->assertionRegistry->register(
            (int)$provider->getProviderId(),
            $assertion->id,
            $expiresAt->format('Y-m-d H:i:s')
        )) {
            throw new LoginException('The module accepted this assertion before.');
        }

        return $assertion;
    }

    /**
     * Verify the signature of an element with the certificates of the provider.
     *
     * @param DOMElement $element
     * @param ProviderInterface $provider
     * @param string $name
     * @throws LoginException
     */
    private function verify(DOMElement $element, ProviderInterface $provider, string $name): void
    {
        try {
            $this->verifier->verify($element, (string)$provider->getIdpX509Cert());
        } catch (SignatureException $exception) {
            throw new LoginException(
                sprintf('The signature of the %s is not valid: %s', $name, $exception->getMessage()),
                0,
                $exception
            );
        }
    }

    /**
     * Find a valid bearer confirmation of the subject.
     *
     * @param Assertion $assertion
     * @param string $acsUrl
     * @param string $requestId
     * @param DateTimeImmutable $now
     * @return SubjectConfirmationData A confirmation with a NotOnOrAfter time
     * @throws LoginException
     */
    private function findBearerConfirmation(
        Assertion $assertion,
        string $acsUrl,
        string $requestId,
        DateTimeImmutable $now
    ): SubjectConfirmationData {
        $reason = 'The assertion has no bearer confirmation.';
        foreach ($assertion->subject?->subjectConfirmations ?? [] as $confirmation) {
            if ($confirmation->method !== ConfirmationMethod::Bearer->value) {
                continue;
            }

            $data = $confirmation->data;
            $reason = match (true) {
                $data === null => 'The bearer confirmation has no data.',
                $data->recipient !== $acsUrl => 'The bearer confirmation is for another recipient.',
                $data->inResponseTo !== $requestId => 'The bearer confirmation does not answer the request.',
                $data->notBefore !== null => 'The bearer confirmation has a NotBefore time.',
                $data->notOnOrAfter === null => 'The bearer confirmation has no NotOnOrAfter time.',
                $data->notOnOrAfter->modify('+' . self::CLOCK_SKEW . ' seconds') <= $now
                    => 'The bearer confirmation has expired.',
                default => null,
            };
            if ($reason === null) {
                return $data;
            }
        }

        throw new LoginException($reason);
    }

    /**
     * Check the validity period and the audience of an assertion.
     *
     * @param Assertion $assertion
     * @param string $entityId
     * @param DateTimeImmutable $now
     * @throws LoginException
     */
    private function checkConditions(Assertion $assertion, string $entityId, DateTimeImmutable $now): void
    {
        $conditions = $assertion->conditions;
        if ($conditions === null) {
            return;
        }

        if ($conditions->notBefore !== null
            && $conditions->notBefore->modify('-' . self::CLOCK_SKEW . ' seconds') > $now
        ) {
            throw new LoginException('The assertion is not valid yet.');
        }

        if ($conditions->notOnOrAfter !== null
            && $conditions->notOnOrAfter->modify('+' . self::CLOCK_SKEW . ' seconds') <= $now
        ) {
            throw new LoginException('The assertion has expired.');
        }

        foreach ($conditions->audienceRestrictions as $restriction) {
            if (!in_array($entityId, $restriction->audiences, true)) {
                throw new LoginException('The assertion is for another audience.');
            }
        }
    }

    /**
     * Check that each authentication statement satisfies the requested authentication context.
     *
     * In SAML, the IdP defines the order of the classes. Thus a minimum comparison accepts a requested class or a
     * different supported class. A better comparison accepts a supported class that is not in the request.
     *
     * @param Assertion $assertion
     * @param array<string,mixed> $settings
     * @throws LoginException
     */
    private function checkAuthnContext(Assertion $assertion, array $settings): void
    {
        $requested = $settings[Settings::REQUESTED_AUTHN_CONTEXT];
        if ($requested === []) {
            return;
        }

        $comparison = AuthnContextComparison::from($settings[Settings::AUTHN_CONTEXT_COMPARISON]);
        foreach ($assertion->authnStatements as $statement) {
            $classRef = $statement->authnContext->classRef;
            if ($classRef === null || $classRef === '') {
                throw new LoginException('The assertion has no authentication context class.');
            }

            $isRequested = in_array($classRef, $requested, true);
            $isSupported = AuthnContextClass::tryFrom($classRef)?->isSupported() === true;
            $isSatisfied = match ($comparison) {
                AuthnContextComparison::Exact => $isRequested,
                AuthnContextComparison::Minimum => $isSupported,
                AuthnContextComparison::Better => $isSupported && !$isRequested,
                AuthnContextComparison::Maximum => false,
            };
            if (!$isSatisfied) {
                throw new LoginException(
                    'The assertion has the authentication context ' . $classRef
                    . ', which does not satisfy the request.'
                );
            }
        }
    }

    /**
     * Describe a status that is not a success.
     *
     * @param StatusCode $code
     * @param string|null $message
     */
    private function describeStatus(StatusCode $code, ?string $message): string
    {
        $codes = [];
        for ($current = $code; $current !== null; $current = $current->subCode) {
            $codes[] = preg_replace('/^urn:oasis:names:tc:SAML:2\.0:status:/', '', $current->value);
        }

        return trim(sprintf('The identity provider refused the login (%s). %s', implode(', ', $codes), $message));
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DOMXPath;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\Source\AdminRole;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;

/**
 * Consumes the SAML response of a test of a provider. It runs the checks of a login. It reports the data that the
 * identity provider sent, and what a login will do with this data.
 *
 * A test logs nobody in, and creates, links or changes no admin user. It also works for an inactive provider. Each test
 * has a login log entry, marked as a test.
 */
readonly class ProviderTester
{
    /**
     * @param ResponseProcessor $responseProcessor
     * @param UserResolver $userResolver
     * @param LoginLogger $loginLogger
     * @param XmlLoader $xmlLoader
     * @param AdminRole $adminRole
     * @param PhishingResistance $phishingResistance
     */
    public function __construct(
        private ResponseProcessor $responseProcessor,
        private UserResolver $userResolver,
        private LoginLogger $loginLogger,
        private XmlLoader $xmlLoader,
        private AdminRole $adminRole,
        private PhishingResistance $phishingResistance
    ) {
    }

    /**
     * Test a provider with a response.
     *
     * @param string $code The code of the provider in the ACS URL
     * @param string $samlResponse The SAMLResponse parameter of the POST, base64-encoded
     * @param string $requestId The ID of the test request that this browser started, from its cookie
     * @param int $testerId The admin user who started the test request
     */
    public function test(string $code, string $samlResponse, string $requestId, int $testerId): TestResult
    {
        try {
            $provider = $this->responseProcessor->getProvider($code);
        } catch (LoginException $exception) {
            $reason = $exception->getMessage();
            $this->loginLogger->log(null, null, null, null, $reason, RequestPurpose::Test);

            return new TestResult($testerId, null, null, $reason);
        }

        try {
            $response = $this->responseProcessor->process(
                $provider,
                $samlResponse,
                $requestId,
                RequestPurpose::Test,
                $testerId
            );
        } catch (ResponseFailure $failure) {
            $this->log($provider, $failure->parsed, $failure->getMessage(), null, null);

            return $this->createResult(
                $testerId,
                $provider,
                $failure->getMessage(),
                $failure->assertion ?? $failure->parsed?->response->assertions[0] ?? null,
                $failure->parsed,
                $failure->xml
            );
        }

        try {
            $match = $this->responseProcessor->previewUser($response);
        } catch (LocalizedException $exception) {
            $this->log($provider, $response->parsed, $exception->getMessage(), null, null);

            return $this->createResult(
                $testerId,
                $provider,
                $exception->getMessage(),
                $response->assertion,
                $response->parsed,
                $response->xml
            );
        }

        $userId = $match->user === null ? null : (int)$match->user->getId();
        $this->log($provider, $response->parsed, $match->reason, $response->email, $userId);

        return $this->createResult(
            $testerId,
            $provider,
            $match->reason === null ? null : 'A login would be refused: ' . $match->reason,
            $response->assertion,
            $response->parsed,
            $response->xml,
            $response,
            $match
        );
    }

    /**
     * Record the test in the login log.
     *
     * @param ProviderInterface $provider
     * @param ParsedResponse|null $parsed
     * @param string|null $failureReason
     * @param string|null $email
     * @param int|null $userId
     */
    private function log(
        ProviderInterface $provider,
        ?ParsedResponse $parsed,
        ?string $failureReason,
        ?string $email,
        ?int $userId
    ): void {
        $this->loginLogger->log(
            (int)$provider->getProviderId(),
            $parsed?->response->assertions[0]?->subject?->nameId?->value,
            $email,
            $userId,
            $failureReason,
            RequestPurpose::Test
        );
    }

    /**
     * Create the result of a test.
     *
     * @param int $testerId
     * @param ProviderInterface $provider
     * @param string|null $failureReason
     * @param Assertion|null $assertion The assertion, verified when $response is given
     * @param ParsedResponse|null $parsed
     * @param string|null $xml
     * @param ProcessedResponse|null $response The processed response, which gives the mapping of the assertion
     * @param UserMatch|null $match
     */
    private function createResult(
        int $testerId,
        ProviderInterface $provider,
        ?string $failureReason,
        ?Assertion $assertion,
        ?ParsedResponse $parsed,
        ?string $xml,
        ?ProcessedResponse $response = null,
        ?UserMatch $match = null
    ): TestResult {
        $resolved = $response?->resolved;
        $nameId = $assertion?->subject?->nameId;
        $statement = $assertion?->authnStatements[0] ?? null;

        return new TestResult(
            $testerId,
            (int)$provider->getProviderId(),
            (string)$provider->getName(),
            $failureReason,
            $resolved !== null,
            $assertion?->issuer->value ?? $parsed?->response->issuer?->value,
            $nameId === null ? null : ['value' => $nameId->value, 'format' => $nameId->format],
            $statement?->authnContext->classRef,
            $response?->isPhishingResistant,
            $statement?->sessionNotOnOrAfter?->format(DATE_ATOM),
            array_map(
                static fn (Attribute $attribute): array => [
                    'name' => $attribute->name,
                    'friendlyName' => $attribute->friendlyName,
                    'values' => array_values($attribute->values),
                ],
                $assertion?->getAttributes() ?? []
            ),
            $resolved === null || $assertion === null ? null : $this->describeMapping($resolved, $assertion),
            $match === null ? null : $this->describeMatch($match),
            $xml === null ? null : $this->indent($xml)
        );
    }

    /**
     * Describe what the mapping of the provider gives, and the authentication methods of the assertion.
     *
     * @param ResolvedAttributes $resolved
     * @param Assertion $assertion
     * @return array<string,mixed>
     */
    private function describeMapping(ResolvedAttributes $resolved, Assertion $assertion): array
    {
        $attributes = $assertion->getAttributes();

        return [
            'user_fields' => $resolved->userFields,
            'custom_attributes' => $resolved->customAttributes,
            'role_id' => $resolved->roleId,
            'role_name' => $this->getRoleName($resolved->roleId),
            'is_role_matched' => $resolved->isRoleMatched,
            'is_denied' => $resolved->isDenied,
            'is_role_synced' => $resolved->isRoleSynced,
            'amr_attribute' => $this->phishingResistance->getAmrAttributeName($attributes),
            'amr_values' => $this->phishingResistance->getAmrValues($attributes),
        ];
    }

    /**
     * Describe the admin user that a login will find.
     *
     * @param UserMatch $match
     * @return array<string,mixed>
     */
    private function describeMatch(UserMatch $match): array
    {
        return [
            'outcome' => $match->outcome->value,
            'user_id' => $match->user === null ? null : (int)$match->user->getId(),
            'username' => $match->user?->getUserName(),
            'reason' => $match->reason,
            'role_id' => $match->roleId,
            'role_name' => $this->getRoleName($match->roleId),
        ];
    }

    /**
     * Get the name of an admin role.
     *
     * @param int|null $roleId
     */
    private function getRoleName(?int $roleId): ?string
    {
        if ($roleId === null) {
            return null;
        }

        return array_find(
            $this->adminRole->toOptionArray(),
            fn (array $option): bool => $option['value'] === $roleId
        )['label'] ?? null;
    }

    /**
     * Indent the XML of a response, to show it.
     *
     * @param string $xml
     * @return string The indented XML, or the original XML when it is not well-formed
     */
    private function indent(string $xml): string
    {
        $document = $this->xmlLoader->load($xml);
        if ($document === null) {
            return $xml;
        }

        foreach (new DOMXPath($document)->query('//text()[normalize-space() = ""]') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        $document->formatOutput = true;

        return (string)$document->saveXML($document->documentElement);
    }
}

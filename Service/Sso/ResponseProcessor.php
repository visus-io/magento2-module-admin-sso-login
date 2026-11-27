<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\AttributeResolver;

/**
 * Reads and checks the SAML response of a login, a test or a re-authentication, the same way for each.
 *
 * The purpose of the response decides what occurs next. The processor logs nobody in and writes no log.
 */
readonly class ResponseProcessor
{
    /**
     * @param ProviderRepositoryInterface $providerRepository
     * @param ResponseReader $responseReader
     * @param ResponseValidator $responseValidator
     * @param AttributeResolver $attributeResolver
     * @param UserResolver $userResolver
     * @param AdminLogin $adminLogin
     * @param PhishingResistance $phishingResistance
     */
    public function __construct(
        private ProviderRepositoryInterface $providerRepository,
        private ResponseReader $responseReader,
        private ResponseValidator $responseValidator,
        private AttributeResolver $attributeResolver,
        private UserResolver $userResolver,
        private AdminLogin $adminLogin,
        private PhishingResistance $phishingResistance
    ) {
    }

    /**
     * Get the provider of an ACS URL.
     *
     * @param string $code The code of the provider in the ACS URL
     * @throws LoginException
     */
    public function getProvider(string $code): ProviderInterface
    {
        try {
            return $this->providerRepository->getByCode($code);
        } catch (NoSuchEntityException) {
            throw new LoginException(sprintf('No identity provider has the code "%s".', $code));
        }
    }

    /**
     * Process a response.
     *
     * A login or a re-authentication needs an active provider. A test does not, so the admin can test a provider before
     * they activate it. A test or a re-authentication must answer a request of the same admin user.
     *
     * @param ProviderInterface $provider
     * @param string $samlResponse The SAMLResponse parameter of the POST, base64-encoded
     * @param string|null $requestId The ID of the request that this browser started, from its cookie
     * @param RequestPurpose $purpose
     * @param int|null $adminUserId The admin user who started a test or a re-authentication
     * @throws ResponseFailure
     */
    public function process(
        ProviderInterface $provider,
        string $samlResponse,
        ?string $requestId,
        RequestPurpose $purpose,
        ?int $adminUserId = null
    ): ProcessedResponse {
        $xml = null;
        $parsed = null;
        $assertion = null;

        try {
            if ($purpose !== RequestPurpose::Test && !$provider->isActive()) {
                throw new LoginException('The identity provider is inactive.');
            }

            $xml = $this->responseReader->decode($samlResponse);
            $parsed = $this->responseReader->parse($xml);
            $request = $this->responseReader->accept($parsed, $provider, $requestId, $purpose);
            $this->checkOwner($request, $purpose, $adminUserId);

            $assertion = $this->responseValidator->validate($parsed, $provider, $request);
            $resolved = $this->attributeResolver->resolve($provider, $assertion->getAttributes());
            $email = $this->userResolver->getEmail($assertion->subject->nameId, $resolved);
        } catch (LoginException|LocalizedException $exception) {
            throw new ResponseFailure($exception->getMessage(), $provider, $xml, $parsed, $assertion, $exception);
        }

        return new ProcessedResponse(
            $provider,
            $purpose,
            $xml,
            $parsed,
            $request,
            $assertion,
            $resolved,
            $email,
            $this->phishingResistance->isPhishingResistant($assertion->getAttributes(), $assertion->authnStatements)
        );
    }

    /**
     * Find the admin user that the response will log in. This method changes nothing.
     *
     * A user that exists but cannot log in, for example an inactive user, gives a refused match.
     *
     * @param ProcessedResponse $response
     * @throws LocalizedException
     */
    public function previewUser(ProcessedResponse $response): UserMatch
    {
        $match = $this->userResolver->preview($response->provider, $response->getNameId(), $response->resolved);
        if ($match->user === null || $match->outcome === UserMatchOutcome::Refused) {
            return $match;
        }

        $refusal = $this->adminLogin->getRefusal($match->user);

        return $refusal === null ? $match : $match->refuse($refusal);
    }

    /**
     * Check that a test or a re-authentication answers a request of the same admin user.
     *
     * @param AuthnRequestInterface $request
     * @param RequestPurpose $purpose
     * @param int|null $adminUserId
     * @throws LoginException
     */
    private function checkOwner(
        AuthnRequestInterface $request,
        RequestPurpose $purpose,
        ?int $adminUserId
    ): void {
        $ownerId = match ($purpose) {
            RequestPurpose::Login => null,
            RequestPurpose::Test => $request->getTestAdminUserId(),
            RequestPurpose::Reauth => $request->getReauthAdminUserId(),
        };
        if ($ownerId !== $adminUserId) {
            throw new LoginException(
                sprintf('The request of the response is %s that another admin user started.', $purpose->describe())
            );
        }
    }
}

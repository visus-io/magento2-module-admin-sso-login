<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseException;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseParser;

/**
 * Reads the SAML response that the identity provider posts, and accepts the request that it answers.
 *
 * Logins, tests of a provider and re-authentications share these steps. Each request only accepts a response of its
 * own purpose, so a response to a test or a re-authentication never logs anyone in.
 */
readonly class ResponseReader
{
    /**
     * @param AuthnRequestRepositoryInterface $authnRequestRepository
     * @param ResponseParser $responseParser
     * @param RequestPurposeResolver $requestPurposeResolver
     */
    public function __construct(
        private AuthnRequestRepositoryInterface $authnRequestRepository,
        private ResponseParser $responseParser,
        private RequestPurposeResolver $requestPurposeResolver
    ) {
    }

    /**
     * Decode the SAMLResponse parameter of the POST.
     *
     * @param string $samlResponse The parameter, base64-encoded
     * @return string The XML of the response
     * @throws LoginException
     */
    public function decode(string $samlResponse): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $xml = base64_decode((string)preg_replace('/\s+/', '', $samlResponse), true);
        if ($xml === false || $xml === '') {
            throw new LoginException('The SAMLResponse parameter is missing or is not valid base64.');
        }

        return $xml;
    }

    /**
     * Parse the XML of a response.
     *
     * @param string $xml
     * @throws LoginException
     */
    public function parse(string $xml): ParsedResponse
    {
        try {
            return $this->responseParser->parse($xml);
        } catch (ResponseException $exception) {
            throw new LoginException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Accept the request that a response answers: it must be the request of this browser, of the provider.
     *
     * @param ParsedResponse $parsed
     * @param ProviderInterface $provider
     * @param string|null $requestId The ID of the request that this browser started, from its cookie
     * @param RequestPurpose $purpose What the request of the response must be for
     * @return AuthnRequestInterface The request, which no other response can answer now
     * @throws LoginException
     */
    public function accept(
        ParsedResponse $parsed,
        ProviderInterface $provider,
        ?string $requestId,
        RequestPurpose $purpose
    ): AuthnRequestInterface {
        $inResponseTo = $parsed->response->inResponseTo;
        if ($inResponseTo === null) {
            throw new LoginException(
                'The response answers no request. The module does not support logins that start at the identity'
                . ' provider.'
            );
        }

        if ($requestId === null || !hash_equals($requestId, $inResponseTo)) {
            throw new LoginException('The response answers a request that this browser did not start.');
        }

        try {
            $request = $this->authnRequestRepository->consume($inResponseTo);
        } catch (NoSuchEntityException) {
            throw new LoginException('The request of the response is unknown, expired or already answered.');
        } catch (LocalizedException $exception) {
            throw new LoginException($exception->getMessage(), 0, $exception);
        }

        if ($request->getProviderId() !== (int)$provider->getProviderId()) {
            throw new LoginException('The module sent the request of the response to another identity provider.');
        }

        $requestPurpose = $this->requestPurposeResolver->resolve($request);
        if ($requestPurpose !== $purpose) {
            throw new LoginException(sprintf(
                'The request of the response is %s, not %s.',
                $requestPurpose->describe(),
                $purpose->describe()
            ));
        }

        return $request;
    }
}

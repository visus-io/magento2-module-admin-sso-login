<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Stdlib\Cookie\CookieSizeLimitReachedException;
use Magento\Framework\Stdlib\Cookie\FailureToSendException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;

/**
 * Starts a login, a test or a re-authentication at a provider. It records the request, and gives this browser the
 * cookie that the response must match.
 */
readonly class RequestStarter
{
    /**
     * @param AuthnRequestBuilder $authnRequestBuilder
     * @param RequestCookie $requestCookie
     */
    public function __construct(
        private AuthnRequestBuilder $authnRequestBuilder,
        private RequestCookie $requestCookie
    ) {
    }

    /**
     * Start a request.
     *
     * @param ProviderInterface $provider An active provider, or any provider for a test
     * @param RequestPurpose $purpose
     * @param int|null $adminUserId The admin user who tests the provider or verifies their identity again
     * @return string The URL of the identity provider to redirect the browser to
     * @throws LoginException When the provider cannot take a login
     * @throws CouldNotSaveException
     * @throws InputException
     * @throws CookieSizeLimitReachedException
     * @throws FailureToSendException
     */
    public function start(
        ProviderInterface $provider,
        RequestPurpose $purpose = RequestPurpose::Login,
        ?int $adminUserId = null
    ): string {
        $login = $this->authnRequestBuilder->build($provider, $purpose, $adminUserId);
        $this->requestCookie->set($login->requestId);

        return $login->url;
    }
}

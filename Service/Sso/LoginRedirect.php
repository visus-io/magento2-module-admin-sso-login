<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * The redirect that starts an SSO login at the identity provider.
 */
readonly class LoginRedirect
{
    /**
     * @param string $requestId The ID of the AuthnRequest, which the response must answer
     * @param string $url The URL of the IdP, with the request in its query string
     */
    public function __construct(
        public string $requestId,
        public string $url
    ) {
    }
}

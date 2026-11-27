<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Session\AdminConfig;

/**
 * Keeps the admin session of the browser when the ACS logs nobody in: a failed login, a test of a provider, or a
 * re-authentication.
 *
 * The IdP posts the response from another site, so the browser does not send the SameSite=Lax admin session cookie.
 * Magento then starts a new, empty admin session before the ACS runs. The cookie of this session can replace the
 * session of the browser, and log out its admin. A response that logs nobody in thus does not send that cookie.
 */
readonly class SessionCookieGuard
{
    private const string SET_COOKIE = 'Set-Cookie';

    /**
     * @param AdminConfig $adminConfig
     */
    public function __construct(
        private AdminConfig $adminConfig
    ) {
    }

    /**
     * Remove the admin session cookie from the headers of the response, and keep the other cookies.
     */
    public function keepBrowserSession(): void
    {
        $prefix = strtolower(self::SET_COOKIE . ': ' . $this->adminConfig->getName() . '=');
        $cookies = [];
        $isRemoved = false;
        foreach ($this->getHeaders() as $header) {
            if (stripos($header, self::SET_COOKIE . ':') !== 0) {
                continue;
            }

            if (str_starts_with(strtolower($header), $prefix)) {
                $isRemoved = true;
            } else {
                $cookies[] = $header;
            }
        }

        if (!$isRemoved) {
            return;
        }

        $this->removeHeaders(self::SET_COOKIE);
        foreach ($cookies as $cookie) {
            $this->addHeader($cookie);
        }
    }

    /**
     * Get the headers that PHP will send.
     *
     * @return string[]
     */
    protected function getHeaders(): array
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        return headers_list();
    }

    /**
     * Remove the headers of a name that PHP will send.
     *
     * @param string $name
     */
    protected function removeHeaders(string $name): void
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        header_remove($name);
    }

    /**
     * Add a header that PHP will send, next to the others of its name.
     *
     * @param string $header
     */
    protected function addHeader(string $header): void
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        header($header, false);
    }
}

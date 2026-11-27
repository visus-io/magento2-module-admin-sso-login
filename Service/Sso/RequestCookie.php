<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\Cookie\CookieSizeLimitReachedException;
use Magento\Framework\Stdlib\Cookie\FailureToSendException;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

/**
 * The cookie that binds an SSO login to the browser that started it.
 *
 * The cookie holds the ID of the AuthnRequest, and the ACS accepts only a response to that request. Thus an attacker
 * cannot post their own valid response into the browser of a different person, and log that person in as the attacker.
 * The IdP posts the response from another site. Thus the cookie must be SameSite=None, and SameSite=None requires
 * Secure.
 */
readonly class RequestCookie
{
    public const string NAME = 'visus_sso_request';

    /**
     * @param CookieManagerInterface $cookieManager
     * @param CookieMetadataFactory $cookieMetadataFactory
     * @param Endpoints $endpoints
     */
    public function __construct(
        private CookieManagerInterface $cookieManager,
        private CookieMetadataFactory $cookieMetadataFactory,
        private Endpoints $endpoints
    ) {
    }

    /**
     * Set the cookie of a request.
     *
     * @param string $requestId
     * @throws InputException
     * @throws CookieSizeLimitReachedException
     * @throws FailureToSendException
     */
    public function set(string $requestId): void
    {
        $this->cookieManager->setPublicCookie(
            self::NAME,
            $requestId,
            $this->getMetadata()->setDuration(AuthnRequestBuilder::LIFETIME)
        );
    }

    /**
     * Get the request ID of the cookie.
     */
    public function get(): ?string
    {
        $value = $this->cookieManager->getCookie(self::NAME);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Delete the cookie.
     *
     * @throws InputException
     * @throws FailureToSendException
     */
    public function delete(): void
    {
        $this->cookieManager->deleteCookie(self::NAME, $this->getMetadata());
    }

    /**
     * Get the metadata of the cookie. The browser sends the cookie only to the ACS URLs, and scripts cannot read it.
     */
    private function getMetadata(): PublicCookieMetadata
    {
        return $this->cookieMetadataFactory->createPublicCookieMetadata()
            ->setPath($this->endpoints->getAcsPath())
            ->setHttpOnly(true)
            ->setSecure(true)
            ->setSameSite('None');
    }
}

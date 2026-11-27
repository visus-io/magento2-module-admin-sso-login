<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProvider;

use Magento\Backend\Model\UrlInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;

/**
 * The URLs of the service provider that an identity provider knows.
 *
 * Each provider is a separate service provider entity, named after its code. The IdP stores these URLs, so they must
 * not change: the assertion consumer service uses this class to find the provider of a response.
 */
readonly class Endpoints
{
    public const string ENTITY_ID_ROUTE = 'visus_sso/saml/metadata';
    public const string ACS_ROUTE = 'visus_sso/saml/acs';
    public const string LOGIN_ROUTE = 'visus_sso/saml/login';
    public const string CODE_PARAM = 'code';

    /**
     * @param UrlInterface $backendUrl
     */
    public function __construct(
        private UrlInterface $backendUrl
    ) {
    }

    /**
     * Get the entity ID of the service provider of an IdP.
     *
     * @param ProviderInterface $provider
     */
    public function getEntityId(ProviderInterface $provider): string
    {
        return $this->getUrl(self::ENTITY_ID_ROUTE, $provider);
    }

    /**
     * Get the URL where the IdP posts its responses.
     *
     * @param ProviderInterface $provider
     */
    public function getAcsUrl(ProviderInterface $provider): string
    {
        return $this->getUrl(self::ACS_ROUTE, $provider);
    }

    /**
     * Get the URL path that contains the ACS URLs of all the providers.
     */
    public function getAcsPath(): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        return (string)parse_url(
            $this->backendUrl->getUrl(self::ACS_ROUTE, ['_nosecret' => true]),
            PHP_URL_PATH
        );
    }

    /**
     * Get the URL that starts an SSO login at the IdP.
     *
     * @param ProviderInterface $provider
     */
    public function getLoginUrl(ProviderInterface $provider): string
    {
        return $this->getUrl(self::LOGIN_ROUTE, $provider);
    }

    /**
     * Get an admin URL of a provider, without the secret key of the admin session.
     *
     * @param string $route
     * @param ProviderInterface $provider
     */
    private function getUrl(string $route, ProviderInterface $provider): string
    {
        return $this->backendUrl->getUrl(
            $route,
            [self::CODE_PARAM => (string)$provider->getCode(), '_nosecret' => true]
        );
    }
}

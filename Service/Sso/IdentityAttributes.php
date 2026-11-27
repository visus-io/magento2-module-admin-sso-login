<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;

/**
 * Reads the custom attributes that the IdP sent at the last SSO login of the current admin user.
 *
 * The attributes come from the linked identity of the provider of the admin session. The class is not readonly, because
 * it keeps the attributes that it read for the rest of the request.
 */
class IdentityAttributes
{
    /**
     * @var array<string,array<string,string[]>> The attributes of each provider ID and admin user ID, for this request
     */
    private array $cache = [];

    /**
     * @param SsoSession $ssoSession
     * @param AuthSession $authSession
     * @param IdentityRepositoryInterface $identityRepository
     */
    public function __construct(
        private readonly SsoSession $ssoSession,
        private readonly AuthSession $authSession,
        private readonly IdentityRepositoryInterface $identityRepository
    ) {
    }

    /**
     * Get the values of each custom attribute.
     *
     * @return array<string,string[]> The values of each custom attribute code, empty when the admin user is not logged
     *     in through SSO
     */
    public function getAll(): array
    {
        $providerId = $this->ssoSession->isSso() ? $this->ssoSession->getProviderId() : null;
        $userId = (int)$this->authSession->getUser()?->getId();
        if ($providerId === null || $userId === 0) {
            return [];
        }

        $key = $providerId . ':' . $userId;
        if (!array_key_exists($key, $this->cache)) {
            try {
                $this->cache[$key] = $this->identityRepository->getByProviderAndAdminUser($providerId, $userId)
                    ->getAttributes();
            } catch (NoSuchEntityException) {
                $this->cache[$key] = [];
            }
        }

        return $this->cache[$key];
    }

    /**
     * Get the values of a custom attribute.
     *
     * @param string $code The code of the custom attribute
     * @return string[] Empty when the IdP did not send the attribute
     */
    public function get(string $code): array
    {
        return $this->getAll()[$code] ?? [];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;

/**
 * Tells which SSO domain and providers control the login of the logged in admin user, who may not change them.
 *
 * Those are the domain of the email address of the user, the provider of this domain, and the provider of the SSO
 * login of the admin session. A domain has a single provider, so these cover every record that makes the user an SSO
 * user. Without the lock, the user can delete their domain, then their provider and its linked identities, and set a
 * password of their own. The user can also disable their provider, or move their domain to another provider. Another
 * admin user makes those changes.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class OwnSsoRecords
{
    /**
     * The type of a domain record.
     */
    public const string DOMAIN = 'domain';

    /**
     * The type of a provider record.
     */
    public const string PROVIDER = 'provider';

    /**
     * @param Auth $auth
     * @param DomainRepositoryInterface $domainRepository
     * @param SsoSession $ssoSession
     */
    public function __construct(
        private readonly Auth $auth,
        private readonly DomainRepositoryInterface $domainRepository,
        private readonly SsoSession $ssoSession
    ) {
    }

    /**
     * Get the IDs of the locked records of a type.
     *
     * @param string $type self::DOMAIN or self::PROVIDER
     * @return int[]
     */
    public function getLockedIds(string $type): array
    {
        return match ($type) {
            self::DOMAIN => array_values(array_filter([$this->getDomain()['domain_id'] ?? null])),
            self::PROVIDER => $this->getLockedProviderIds(),
            default => [],
        };
    }

    /**
     * Tell if a record controls the login of the logged in admin user.
     *
     * @param string $type self::DOMAIN or self::PROVIDER
     * @param int $id
     */
    public function isLocked(string $type, int $id): bool
    {
        return $id > 0 && in_array($id, $this->getLockedIds($type), true);
    }

    /**
     * Refuse a change of a record that controls the login of the logged in admin user.
     *
     * @param string $type self::DOMAIN or self::PROVIDER
     * @param int $id
     * @param string $label The name of the record in the message
     * @throws LocalizedException When the record is locked
     */
    public function assertUnlocked(string $type, int $id, string $label): void
    {
        if (!$this->isLocked($type, $id)) {
            return;
        }

        throw new LocalizedException(
            $type === self::DOMAIN
                ? __(
                    'You cannot change the "%1" domain because it controls your own SSO login. '
                    . 'Ask another admin user to change it.',
                    $label
                )
                : __(
                    'You cannot change the "%1" identity provider because it controls your own SSO login. '
                    . 'Ask another admin user to change it.',
                    $label
                )
        );
    }

    /**
     * Get the IDs of the providers of the domain and of the SSO login.
     *
     * @return int[]
     */
    private function getLockedProviderIds(): array
    {
        $providerIds = [$this->getDomain()['provider_id'] ?? null, $this->ssoSession->getProviderId()];

        return array_values(array_unique(array_filter($providerIds)));
    }

    /**
     * Get the domain of the email address of the logged in admin user.
     *
     * @return array{domain_id:int,provider_id:int}|null Null when no user is logged in, or the email has no domain
     */
    private function getDomain(): ?array
    {
        $user = $this->auth->getUser();
        $email = $user instanceof User ? (string)$user->getEmail() : '';
        if ($email === '') {
            return null;
        }

        try {
            $domain = $this->domainRepository->getByEmail($email);
        } catch (LocalizedException) {
            return null;
        }

        return [
            'domain_id' => (int)$domain->getDomainId(),
            'provider_id' => (int)$domain->getProviderId(),
        ];
    }
}

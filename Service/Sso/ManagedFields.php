<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * Tells which fields of an admin user single sign-on manages, so that the user cannot change them in Magento.
 *
 * The email address identifies the user, and SSO sets the username of the users it creates, so SSO always manages both.
 * SSO manages each other field that a provider of the user maps to an IdP attribute. The providers of the user are the
 * providers that link an identity of the user, and the provider of the domain of the email address. SSO manages the
 * role when one of these providers sets it at each login.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ManagedFields
{
    private const string EMAIL = 'email';
    private const string USERNAME = 'username';

    /**
     * @param ManagedUser $managedUser
     * @param ProviderRepositoryInterface $providerRepository
     * @param Settings $settings
     */
    public function __construct(
        private readonly ManagedUser $managedUser,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly Settings $settings
    ) {
    }

    /**
     * Get the fields of the admin user that single sign-on manages.
     *
     * @param User $user
     * @return string[] Empty when SSO does not manage the user
     */
    public function getFields(User $user): array
    {
        try {
            if (!$this->managedUser->isManaged($user)) {
                return [];
            }
        } catch (LocalizedException) {
            return [];
        }

        $fields = [self::EMAIL, self::USERNAME];
        foreach ($this->getProviderSettings($user) as $settings) {
            foreach ($settings[Settings::ATTRIBUTE_MAPPING] as $field => $attribute) {
                if ($attribute !== null) {
                    $fields[] = (string)$field;
                }
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * Tell if single sign-on manages the role of the admin user.
     *
     * This is true when a provider of the user sets the role at each login.
     *
     * @param User $user
     */
    public function isRoleManaged(User $user): bool
    {
        try {
            if (!$this->managedUser->isManaged($user)) {
                return false;
            }
        } catch (LocalizedException) {
            return false;
        }

        foreach ($this->getProviderSettings($user) as $settings) {
            $roleMapping = $settings[Settings::ROLE_MAPPING];
            if ($roleMapping[Settings::SYNC_ON_LOGIN] && $roleMapping[Settings::RULES]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the normalized settings of each provider of the admin user.
     *
     * @param User $user
     * @return iterable<array<string,mixed>>
     */
    private function getProviderSettings(User $user): iterable
    {
        try {
            $providerIds = $this->managedUser->getProviderIds($user);
        } catch (LocalizedException) {
            return;
        }

        foreach ($providerIds as $providerId) {
            try {
                yield $this->settings->normalize($this->providerRepository->getById($providerId)->getSettings());
            } catch (LocalizedException) {
                continue;
            }
        }
    }
}

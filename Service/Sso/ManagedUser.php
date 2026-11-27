<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\LocalizedException;
use Magento\User\Api\Data\UserInterface;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;

/**
 * Tells if single sign-on manages an admin user, so that the user has no password of its own.
 *
 * SSO manages a user that a provider links. SSO also manages a user whose email address belongs to a verified domain of
 * a provider, before their first SSO login too. A linked user stays managed after the delete of their domain, until the
 * delete of the provider removes the link. The email address before an unsaved change also counts, so a user cannot
 * leave the domain and set a password in the same save.
 */
readonly class ManagedUser
{
    /**
     * @param IdentityResource $identityResource
     * @param DomainRepositoryInterface $domainRepository
     */
    public function __construct(
        private IdentityResource $identityResource,
        private DomainRepositoryInterface $domainRepository
    ) {
    }

    /**
     * Tell if single sign-on manages the admin user.
     *
     * @param UserInterface $user
     * @throws LocalizedException When the module cannot read the linked identities
     */
    public function isManaged(UserInterface $user): bool
    {
        $userId = (int)$user->getId();
        if ($userId > 0 && $this->identityResource->hasAdminUser($userId)) {
            return true;
        }

        $emails = [(string)$user->getEmail()];
        if ($user instanceof User) {
            $emails[] = (string)$user->getOrigData('email');
        }

        return array_any(array_unique(array_filter($emails)), $this->hasDomain(...));
    }

    /**
     * Get the IDs of the providers of the admin user.
     *
     * Those are the providers that link an identity of the user, then the provider of the domain of its email address.
     *
     * @param UserInterface $user
     * @return int[]
     * @throws LocalizedException When the module cannot read the linked identities
     */
    public function getProviderIds(UserInterface $user): array
    {
        $userId = (int)$user->getId();
        $providerIds = $userId > 0 ? $this->identityResource->getProviderIdsByAdminUser($userId) : [];
        $providerIds[] = $this->getDomainProviderId((string)$user->getEmail());

        return array_values(array_unique(array_filter($providerIds)));
    }

    /**
     * Tell if the email address belongs to a domain of a provider.
     *
     * @param string $email
     */
    private function hasDomain(string $email): bool
    {
        return $this->getDomainProviderId($email) !== null;
    }

    /**
     * Get the ID of the provider of the domain of the email address.
     *
     * @param string $email
     * @return int|null Null when the email address belongs to no domain
     */
    private function getDomainProviderId(string $email): ?int
    {
        try {
            return (int)$this->domainRepository->getByEmail($email)->getProviderId();
        } catch (LocalizedException) {
            return null;
        }
    }
}

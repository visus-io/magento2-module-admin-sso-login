<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Exception;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Validator\Locale as LocaleValidator;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentityInterfaceFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Api\EventsInterface;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;

/**
 * Finds the admin user of an SSO login, and links or creates it on the first login.
 *
 * A NameID that the provider linked before gives its admin user. If not, the email address of the login must belong to
 * a domain of the provider. The resolver then links the admin user with that email address. If there is no such user
 * and the provider provisions users, the resolver creates one. Thus a provider links only accounts of its own domains.
 * A NameID that it linked before still gives its admin user without that check.
 *
 * The resolver finds a linked user with a different NameID by email address in the same way. This occurs, for example,
 * after the IdP changed its NameID format. The identity of the user then receives the new NameID.
 *
 * The username of a created admin user is its email address. When the email address is longer than the 40 characters
 * of a Magento username, the username is SSO_ and a hash of the email address instead, so the same email address always
 * gives the same username. When another admin user already has that username, for example a user whose email address
 * changed after SSO created it, the username is SSO_ and a random value instead. A login never changes the username of
 * an existing admin user, even when it differs from the email address.
 *
 * Each login copies the mapped fields to the admin user, but not the email address and the user name. Thus the fields
 * that single sign-on manages stay the same as at the identity provider. The resolver does not copy an interface locale
 * that is not in the locale list of Magento, as the account forms of Magento also ignore such a locale. The locale is
 * part of the names of translation files and static paths.
 *
 * When a login links an existing admin user to the provider for the first time, the resolver replaces the password of
 * the user with a random one, as a created user receives. While SSO manages the user, the module refuses a password
 * login anyway. But without the replacement, the password from before SSO would work again once SSO no longer manages
 * the user: after the delete of the provider, which needs the delete of its domains first, or of the module. A user
 * that then needs a password sets a new one through the forgot password page. A new NameID of a linked user does not
 * replace the password again.
 *
 * After a login saved the user and its identity, the resolver dispatches EventsInterface::USER_RESOLVE_AFTER. A test of
 * the provider shows the same decisions, changes nothing, and dispatches no event.
 */
readonly class UserResolver
{
    private const string EMAIL = 'email';
    private const string USERNAME = 'username';
    private const string FIRSTNAME = 'firstname';
    private const string LASTNAME = 'lastname';
    private const string ROLE_ID = 'role_id';
    private const string INTERFACE_LOCALE = 'interface_locale';

    /**
     * The length of the admin_user.username column of Magento.
     */
    private const int USERNAME_MAX_LENGTH = 40;

    private const string GENERATED_USERNAME_PREFIX = 'SSO_';

    /**
     * @param IdentityRepositoryInterface $identityRepository
     * @param IdentityInterfaceFactory $identityFactory
     * @param DomainRepositoryInterface $domainRepository
     * @param UserFactory $userFactory
     * @param UserResource $userResource
     * @param UserCollectionFactory $userCollectionFactory
     * @param LocaleValidator $localeValidator
     * @param EventManager $eventManager
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private IdentityRepositoryInterface $identityRepository,
        private IdentityInterfaceFactory $identityFactory,
        private DomainRepositoryInterface $domainRepository,
        private UserFactory $userFactory,
        private UserResource $userResource,
        private UserCollectionFactory $userCollectionFactory,
        private LocaleValidator $localeValidator,
        private EventManager $eventManager,
        private EncryptorInterface $encryptor
    ) {
    }

    /**
     * Get the email address of a login: the mapped email attribute, or else the NameID when it is an email address.
     *
     * A NameID without a format, or with the unspecified format, is frequently the email address, as Validator assumes.
     *
     * @param NameId $nameId
     * @param ResolvedAttributes $attributes
     */
    public function getEmail(NameId $nameId, ResolvedAttributes $attributes): ?string
    {
        $email = $attributes->userFields[self::EMAIL] ?? null;
        if ($email !== null && $email !== '') {
            return $email;
        }

        $format = NameIdFormat::tryFrom((string)$nameId->format);
        if ($format === NameIdFormat::EmailAddress
            || (in_array($nameId->format, [null, NameIdFormat::Unspecified->value], true)
                && filter_var($nameId->value, FILTER_VALIDATE_EMAIL) !== false)
        ) {
            return $nameId->value === '' ? null : $nameId->value;
        }

        return null;
    }

    /**
     * Get the admin user of a login, and record the login on its identity.
     *
     * @param ProviderInterface $provider
     * @param NameId $nameId
     * @param ResolvedAttributes $attributes
     * @throws LoginException
     */
    public function resolve(ProviderInterface $provider, NameId $nameId, ResolvedAttributes $attributes): User
    {
        $this->checkDenied($attributes);

        $providerId = (int)$provider->getProviderId();
        $email = $this->getEmail($nameId, $attributes);
        $identity = $this->getLinkedIdentity($providerId, $nameId);
        $isNew = false;
        $isLinked = false;
        if ($identity !== null) {
            $user = $this->getUserOfIdentity($identity);
        } else {
            $user = $this->findUser($provider, $email);
            if ($user === null) {
                $this->checkNewUser($email, $attributes);
                $user = $this->createUser((string)$email, $attributes);
                $isNew = true;
            }

            $identity = $this->getIdentityOfUser($providerId, (int)$user->getId());
            if ($identity === null) {
                $identity = $this->identityFactory->create()
                    ->setProviderId($providerId)
                    ->setAdminUserId((int)$user->getId());
                $isLinked = !$isNew;
            }

            $identity->setNameId($nameId->value);
        }

        $isRoleChanged = $this->isRoleChanged($user, $attributes);
        if ($isRoleChanged) {
            $user->setData(self::ROLE_ID, $attributes->roleId);
        }

        if ($this->applyUserFields($user, $attributes) || $isRoleChanged) {
            $this->save($user, 'The module cannot update the admin user');
        }

        // replacePassword() also gives the loaded user the new hash, so a later save of this user does not write the
        // old hash back.
        if ($isLinked) {
            $this->replacePassword($user);
        }

        $identity->setEmail($email)
            ->setAttributes($attributes->customAttributes)
            ->setLastLoginAt(gmdate('Y-m-d H:i:s'));

        try {
            $this->identityRepository->save($identity);
        } catch (LocalizedException $exception) {
            throw new LoginException(
                'The module cannot save the SSO identity: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        $this->eventManager->dispatch(EventsInterface::USER_RESOLVE_AFTER, [
            'user' => $user,
            'identity' => $identity,
            'provider' => $provider,
            'attributes' => $attributes,
            'is_new' => $isNew,
            'is_role_changed' => $isRoleChanged,
            'is_linked' => $isLinked,
        ]);

        return $user;
    }

    /**
     * Find the admin user that a login will find. This method changes nothing.
     *
     * @param ProviderInterface $provider
     * @param NameId $nameId
     * @param ResolvedAttributes $attributes
     */
    public function preview(ProviderInterface $provider, NameId $nameId, ResolvedAttributes $attributes): UserMatch
    {
        $user = null;

        try {
            $this->checkDenied($attributes);

            $email = $this->getEmail($nameId, $attributes);
            $identity = $this->getLinkedIdentity((int)$provider->getProviderId(), $nameId);
            if ($identity !== null) {
                $user = $this->getUserOfIdentity($identity);
                $outcome = UserMatchOutcome::Existing;
            } else {
                $user = $this->findUser($provider, $email);
                $outcome = $user === null ? UserMatchOutcome::Create : UserMatchOutcome::Link;
                if ($user === null) {
                    $this->checkNewUser($email, $attributes);
                }
            }
        } catch (LoginException $exception) {
            return new UserMatch(UserMatchOutcome::Refused, $user, $exception->getMessage());
        }

        $roleId = $user === null || $this->isRoleChanged($user, $attributes) ? $attributes->roleId : null;

        return new UserMatch($outcome, $user, null, $roleId);
    }

    /**
     * Refuse a user that the role mapping denies.
     *
     * @param ResolvedAttributes $attributes
     * @throws LoginException
     */
    private function checkDenied(ResolvedAttributes $attributes): void
    {
        if ($attributes->isDenied) {
            throw new LoginException('No role rule matches the groups of the user, and the provider denies them.');
        }
    }

    /**
     * Get the identity that links the NameID to an admin user.
     *
     * @param int $providerId
     * @param NameId $nameId
     * @return IdentityInterface|null Null when no identity links the NameID
     * @throws LoginException
     */
    private function getLinkedIdentity(int $providerId, NameId $nameId): ?IdentityInterface
    {
        try {
            return $this->identityRepository->getByProviderAndNameId($providerId, $nameId->value);
        } catch (NoSuchEntityException) {
            return null;
        } catch (LocalizedException $exception) {
            throw new LoginException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Get the admin user of an identity.
     *
     * @param IdentityInterface $identity
     * @throws LoginException
     */
    private function getUserOfIdentity(IdentityInterface $identity): User
    {
        $user = $this->loadUser((int)$identity->getAdminUserId());
        if (!$user->getId()) {
            throw new LoginException('The admin user of the identity does not exist.');
        }

        return $user;
    }

    /**
     * Tell if the login changes the role of an existing admin user.
     *
     * @param User $user
     * @param ResolvedAttributes $attributes
     */
    private function isRoleChanged(User $user, ResolvedAttributes $attributes): bool
    {
        return $attributes->isRoleSynced && $attributes->roleId !== null
            && (int)$user->getRole()->getId() !== $attributes->roleId;
    }

    /**
     * Copy the mapped fields of the login to an existing admin user.
     *
     * The email address and the user name identify the user, so a login never changes them.
     *
     * @param User $user
     * @param ResolvedAttributes $attributes
     * @return bool True if a field changed
     */
    private function applyUserFields(User $user, ResolvedAttributes $attributes): bool
    {
        $isChanged = false;
        foreach ($this->getUserFields($attributes) as $field => $value) {
            if (in_array($field, [self::EMAIL, self::USERNAME], true)
                || (string)$user->getData($field) === $value
            ) {
                continue;
            }

            $user->setData($field, $value);
            $isChanged = true;
        }

        return $isChanged;
    }

    /**
     * Get the mapped fields that an admin user may take.
     *
     * This method leaves out the username, and an interface locale that is not in the locale list of Magento.
     *
     * @param ResolvedAttributes $attributes
     * @return array<string,string>
     */
    private function getUserFields(ResolvedAttributes $attributes): array
    {
        $fields = $attributes->userFields;
        unset($fields[self::USERNAME]);
        $locale = $fields[self::INTERFACE_LOCALE] ?? null;
        if ($locale !== null && !$this->localeValidator->isValid($locale)) {
            unset($fields[self::INTERFACE_LOCALE]);
        }

        return $fields;
    }

    /**
     * Get the identity that links an admin user to the provider, under another NameID.
     *
     * A provider links an admin user once, so a new NameID replaces the old one.
     *
     * @param int $providerId
     * @param int $adminUserId
     * @throws LoginException
     */
    private function getIdentityOfUser(int $providerId, int $adminUserId): ?IdentityInterface
    {
        try {
            return $this->identityRepository->getByProviderAndAdminUser($providerId, $adminUserId);
        } catch (NoSuchEntityException) {
            return null;
        } catch (LocalizedException $exception) {
            throw new LoginException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Find the admin user of an email address of a domain of the provider.
     *
     * @param ProviderInterface $provider
     * @param string|null $email
     * @return User|null Null when no admin user has the email, and the provider provisions users
     * @throws LoginException
     */
    private function findUser(ProviderInterface $provider, ?string $email): ?User
    {
        if ($email === null) {
            throw new LoginException(
                'The login has no email address. Thus the module cannot link it to an admin user.'
            );
        }

        try {
            $domain = $this->domainRepository->getByEmail($email);
        } catch (LocalizedException) {
            $domain = null;
        }

        if ($domain === null || $domain->getProviderId() !== (int)$provider->getProviderId()) {
            throw new LoginException(sprintf('The domain of %s does not belong to the identity provider.', $email));
        }

        $users = $this->userCollectionFactory->create()->addFieldToFilter(self::EMAIL, $email);
        if ($users->getSize() > 1) {
            throw new LoginException(sprintf('More than one admin user has the email address %s.', $email));
        }

        if ($users->getSize() === 1) {
            /** @var User $user */
            $user = $users->getFirstItem();

            return $this->loadUser((int)$user->getId());
        }

        if (!$provider->isAutoProvision()) {
            throw new LoginException(sprintf('No admin user has the email address %s.', $email));
        }

        return null;
    }

    /**
     * Check that a login has what a new admin user needs.
     *
     * @param string|null $email
     * @param ResolvedAttributes $attributes
     * @throws LoginException
     */
    private function checkNewUser(?string $email, ResolvedAttributes $attributes): void
    {
        if ($email === null) {
            throw new LoginException(
                'The login has no email address. Thus the module cannot link it to an admin user.'
            );
        }

        foreach ([self::FIRSTNAME, self::LASTNAME] as $field) {
            if (($attributes->userFields[$field] ?? '') === '') {
                throw new LoginException(
                    sprintf('The login has no %s. Thus the module cannot create the admin user.', $field)
                );
            }
        }

        if ($attributes->roleId === null) {
            throw new LoginException('The provider has no role for a new admin user.');
        }
    }

    /**
     * Create the admin user of a login that checkNewUser() accepts.
     *
     * @param string $email
     * @param ResolvedAttributes $attributes
     * @throws LoginException
     */
    private function createUser(string $email, ResolvedAttributes $attributes): User
    {
        $fields = $this->getUserFields($attributes);
        $user = $this->userFactory->create();
        foreach ($fields as $field => $value) {
            $user->setData($field, $value);
        }

        $user->setData(self::EMAIL, $email)
            ->setData(self::USERNAME, $this->getUsername($email))
            ->setPassword($this->getRandomPassword())
            ->setIsActive(1)
            ->setData(self::ROLE_ID, $attributes->roleId);

        return $this->save($user, 'The module cannot create the admin user');
    }

    /**
     * Get a random password that meets the password rules of Magento: it has letters and digits.
     */
    private function getRandomPassword(): string
    {
        return 'Sso1' . bin2hex(random_bytes(32));
    }

    /**
     * Replace the password of an existing admin user with a random one.
     *
     * The method writes the hash directly, because RefusePasswordChange refuses a save that changes the password of a
     * user that SSO manages. Nobody enters this password, so Magento does not record it in the password history.
     *
     * @param User $user
     * @throws LoginException
     */
    private function replacePassword(User $user): void
    {
        $hash = $this->encryptor->getHash($this->getRandomPassword(), true);

        try {
            $this->userResource->getConnection()->update(
                $this->userResource->getMainTable(),
                ['password' => $hash],
                ['user_id = ?' => (int)$user->getId()]
            );
        } catch (Exception $exception) {
            throw new LoginException(
                'The module cannot replace the password of the admin user: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        $user->setData('password', $hash)->setOrigData('password', $hash);
    }

    /**
     * Get the username of a created admin user: its email address, or SSO_ and a hash of a too long email address.
     *
     * When another admin user has this username, the username is SSO_ and 32 random hexadecimal digits instead. The
     * lookup ignores case, like the unique index of admin_user.username.
     *
     * @param string $email
     */
    private function getUsername(string $email): string
    {
        $username = mb_strlen($email) <= self::USERNAME_MAX_LENGTH
            ? $email
            : self::GENERATED_USERNAME_PREFIX . substr(hash('sha256', mb_strtolower($email)), 0, 32);

        if (!$this->userResource->loadByUsername($username)) {
            return $username;
        }

        return self::GENERATED_USERNAME_PREFIX . bin2hex(random_bytes(16));
    }

    /**
     * Save an admin user.
     *
     * @param User $user
     * @param string $error
     * @throws LoginException
     */
    private function save(User $user, string $error): User
    {
        try {
            $this->userResource->save($user);
        } catch (Exception $exception) {
            throw new LoginException($error . ': ' . $exception->getMessage(), 0, $exception);
        }

        return $user;
    }

    /**
     * Load an admin user.
     *
     * @param int $userId
     * @return User A user without ID when it does not exist
     */
    private function loadUser(int $userId): User
    {
        $user = $this->userFactory->create();
        $this->userResource->load($user, $userId);

        return $user;
    }
}

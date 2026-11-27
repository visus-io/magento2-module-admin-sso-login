<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;

/**
 * The SSO data of an admin session.
 *
 * The data is in one key of the admin session, so other session data cannot overwrite it. The data is in the admin
 * session, not in a session namespace of its own, so an admin logout clears it. The data names the admin user that
 * logged in. It is valid only while that user stays logged in, and it never applies to a different user.
 */
readonly class SsoSession
{
    /**
     * The key of the admin session data that holds the SSO data.
     */
    private const string KEY = 'visus_admin_sso';

    /**
     * The key of the SSO data that holds the provider ID.
     */
    private const string PROVIDER_ID = 'provider_id';

    /**
     * The key of the SSO data that tells if the IdP authenticated the user with a phishing-resistant method.
     */
    private const string PHISHING_RESISTANT = 'phishing_resistant';

    /**
     * The key of the SSO data that holds the ID of the admin user who logged in.
     */
    private const string USER_ID = 'user_id';

    /**
     * @param AuthSession $authSession
     */
    public function __construct(
        private AuthSession $authSession
    ) {
    }

    /**
     * Mark the admin session of the logged in admin user as an SSO session.
     *
     * @param int $providerId The provider of the SSO login
     * @param bool $isPhishingResistant True if the IdP authenticated the user with a phishing-resistant method
     */
    public function start(int $providerId, bool $isPhishingResistant): void
    {
        $this->authSession->setData(
            self::KEY,
            [
                self::PROVIDER_ID => $providerId,
                self::PHISHING_RESISTANT => $isPhishingResistant,
                self::USER_ID => $this->getUserId(),
            ]
        );
    }

    /**
     * Get the provider of the SSO login.
     *
     * @return int|null Null when the admin session is not an SSO session
     */
    public function getProviderId(): ?int
    {
        $providerId = $this->getData()[self::PROVIDER_ID] ?? null;

        return is_int($providerId) ? $providerId : null;
    }

    /**
     * Check if an admin is logged in through SSO.
     */
    public function isSso(): bool
    {
        return $this->authSession->isLoggedIn() && $this->getProviderId() !== null;
    }

    /**
     * Check if an admin is logged in through SSO, with a phishing-resistant method at the IdP.
     *
     * The SSO data of a session that started before the module recorded the method has no flag. Such a session needs
     * 2FA.
     */
    public function isPhishingResistant(): bool
    {
        return $this->isSso() && ($this->getData()[self::PHISHING_RESISTANT] ?? null) === true;
    }

    /**
     * Get the SSO data, if the logged in admin user is the one who started it.
     *
     * The data of a session that started before the module recorded the admin user counts as no SSO data.
     *
     * @return array<string,mixed>
     */
    private function getData(): array
    {
        $data = $this->authSession->getData(self::KEY);
        $userId = $this->getUserId();

        return is_array($data) && $userId !== null && ($data[self::USER_ID] ?? null) === $userId ? $data : [];
    }

    /**
     * Get the ID of the logged in admin user.
     */
    private function getUserId(): ?int
    {
        $userId = (int)$this->authSession->getUser()?->getId();

        return $userId > 0 ? $userId : null;
    }
}

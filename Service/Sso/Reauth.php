<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;

/**
 * The proof, in an admin session, that its user verified their identity again at the identity provider.
 *
 * For a user that single sign-on manages, the proof replaces the current password of the identity check of Magento. The
 * proof is valid for a short time and for one identity check, as a user enters the password of Magento for each save.
 * The proof stays in the admin session, so an admin logout clears it.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class Reauth
{
    /**
     * How long the proof is valid, in seconds.
     */
    public const int VALIDITY = 300;

    private const string KEY = 'visus_admin_sso_reauth';
    private const string USER_ID = 'user_id';
    private const string VERIFIED_AT = 'verified_at';

    /**
     * @param AuthSession $authSession
     */
    public function __construct(
        private readonly AuthSession $authSession
    ) {
    }

    /**
     * Record that the user of the admin session verified their identity again.
     */
    public function markVerified(): void
    {
        $this->authSession->setData(self::KEY, [
            self::USER_ID => (int)$this->authSession->getUser()?->getId(),
            self::VERIFIED_AT => time(),
        ]);
    }

    /**
     * Tell if the admin session holds a valid proof for the admin user. The method always uses up the proof.
     *
     * @param int $adminUserId
     */
    public function consume(int $adminUserId): bool
    {
        $isVerified = $this->isVerified($adminUserId);
        $this->authSession->unsetData(self::KEY);

        return $isVerified;
    }

    /**
     * Tell if the admin session holds a valid proof, without using it up.
     *
     * @param int $adminUserId
     */
    public function isVerified(int $adminUserId): bool
    {
        $data = $this->authSession->getData(self::KEY);
        if (!is_array($data) || !is_int($data[self::VERIFIED_AT] ?? null)) {
            return false;
        }

        $age = time() - $data[self::VERIFIED_AT];

        return $adminUserId > 0 && ($data[self::USER_ID] ?? null) === $adminUserId
            && $age >= 0 && $age <= self::VALIDITY;
    }
}

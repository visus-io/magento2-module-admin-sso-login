<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\TwoFactorAuth;

use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;

/**
 * Lets an SSO session skip the two-factor authentication of Magento, when the IdP used a phishing-resistant method.
 *
 * Only a phishing-resistant authentication at the IdP, such as a passkey, a security key or a smart card, replaces
 * the 2FA of Magento. Any other SSO login, and a password login of the same user, still needs 2FA.
 */
readonly class GrantSsoSession
{
    /**
     * @param SsoSession $ssoSession
     */
    public function __construct(
        private SsoSession $ssoSession
    ) {
    }

    /**
     * Grant the 2FA of a phishing-resistant SSO session.
     *
     * @param TfaSessionInterface $subject
     * @param bool $result
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterIsGranted(TfaSessionInterface $subject, bool $result): bool
    {
        return $result || $this->ssoSession->isPhishingResistant();
    }
}

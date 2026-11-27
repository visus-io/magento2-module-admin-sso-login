<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass as ContextClass;

/**
 * The SAML authentication context classes that a provider may request.
 */
readonly class AuthnContextClass implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $options = [];
        foreach (ContextClass::cases() as $class) {
            if (!$class->isSupported()) {
                continue;
            }

            $label = match ($class) {
                ContextClass::PasswordProtectedTransport => __('Password Over Protected Transport'),
                ContextClass::Kerberos => __('Kerberos'),
                ContextClass::MobileTwoFactorContract => __('Mobile Two-Factor'),
                ContextClass::SmartcardPki => __('Smartcard PKI'),
                ContextClass::SoftwarePki => __('Software PKI'),
                ContextClass::TimeSyncToken => __('Time-Synchronized Token'),
                ContextClass::TlsClient => __('TLS Client Certificate'),
                ContextClass::X509 => __('X.509 Certificate'),
            };
            $options[] = ['value' => $class->value, 'label' => $label];
        }

        return $options;
    }
}

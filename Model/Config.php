<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Visus\AdminSsoLogin\Model\Config\Backend\ChangeLogLifetime;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class Config
{
    public const string XML_PATH_LOGIN_LOG_LIFETIME = 'admin/visus_sso/login_log_lifetime';
    public const string XML_PATH_PROVIDER_LOG_LIFETIME = 'admin/visus_sso/provider_log_lifetime';
    public const string XML_PATH_DOMAIN_LOG_LIFETIME = 'admin/visus_sso/domain_log_lifetime';
    public const string XML_PATH_SP_KEY_LOG_LIFETIME = 'admin/visus_sso/sp_key_log_lifetime';
    public const string XML_PATH_SP_KEY_EXPIRY_WARNING_DAYS = 'admin/visus_sso/sp_key_expiry_warning_days';
    public const string XML_PATH_SP_KEY_EXPIRY_EMAIL_RECIPIENTS = 'admin/visus_sso/sp_key_expiry_email_recipients';
    public const string XML_PATH_SP_KEY_EXPIRY_EMAIL_IDENTITY = 'admin/visus_sso/sp_key_expiry_email_identity';
    public const string XML_PATH_SP_KEY_EXPIRY_EMAIL_TEMPLATE = 'admin/visus_sso/sp_key_expiry_email_template';
    public const string XML_PATH_API_TOKEN_ENABLED = 'admin/visus_sso/api_token_enabled';
    public const string XML_PATH_API_TOKEN_LIFETIME = 'admin/visus_sso/api_token_lifetime';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Get the number of days that the module keeps login log entries.
     *
     * The value 0 keeps the entries with no time limit.
     */
    public function getLoginLogLifetime(): int
    {
        return max(0, (int)$this->scopeConfig->getValue(self::XML_PATH_LOGIN_LOG_LIFETIME));
    }

    /**
     * Get the number of days that the module keeps provider change log entries.
     *
     * The value 0 keeps the entries with no time limit. A shorter lifetime than the minimum, such as a value set
     * outside the admin, becomes the minimum.
     */
    public function getProviderLogLifetime(): int
    {
        return $this->getChangeLogLifetime(self::XML_PATH_PROVIDER_LOG_LIFETIME);
    }

    /**
     * Get the number of days that the module keeps domain change log entries.
     *
     * The value 0 keeps the entries with no time limit. A shorter lifetime than the minimum, such as a value set
     * outside the admin, becomes the minimum.
     */
    public function getDomainLogLifetime(): int
    {
        return $this->getChangeLogLifetime(self::XML_PATH_DOMAIN_LOG_LIFETIME);
    }

    /**
     * Get the number of days that the module keeps service provider key change log entries.
     *
     * The value 0 keeps the entries with no time limit. A shorter lifetime than the minimum, such as a value set
     * outside the admin, becomes the minimum.
     */
    public function getSpKeyLogLifetime(): int
    {
        return $this->getChangeLogLifetime(self::XML_PATH_SP_KEY_LOG_LIFETIME);
    }

    /**
     * Get the number of days that the module keeps the entries of a log.
     *
     * @param string $path The configuration path of the lifetime of the log, one of the XML_PATH_*_LOG_LIFETIME
     * @return int 0 to keep the entries with no time limit
     */
    public function getLogLifetime(string $path): int
    {
        return $path === self::XML_PATH_LOGIN_LOG_LIFETIME
            ? $this->getLoginLogLifetime()
            : $this->getChangeLogLifetime($path);
    }

    /**
     * Get the number of days before the service provider certificate expires that the admins receive a warning.
     *
     * A value under 1, such as a value set outside the admin, becomes 1.
     */
    public function getSpKeyExpiryWarningDays(): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_SP_KEY_EXPIRY_WARNING_DAYS));
    }

    /**
     * Get the email addresses that receive the service provider certificate expiry notices.
     *
     * @return string[] No address when no one receives the notices by email
     */
    public function getSpKeyExpiryEmailRecipients(): array
    {
        $value = (string)$this->scopeConfig->getValue(self::XML_PATH_SP_KEY_EXPIRY_EMAIL_RECIPIENTS);

        return array_values(array_filter(preg_split('/[,;\s]+/', $value) ?: []));
    }

    /**
     * Get the sender identity of the service provider certificate expiry notices, such as "general".
     */
    public function getSpKeyExpiryEmailIdentity(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_SP_KEY_EXPIRY_EMAIL_IDENTITY);
    }

    /**
     * Get the email template of the service provider certificate expiry notices.
     */
    public function getSpKeyExpiryEmailTemplate(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_SP_KEY_EXPIRY_EMAIL_TEMPLATE);
    }

    /**
     * Tell if an admin user that single sign-on manages can receive an API token after a re-authentication.
     */
    public function isApiTokenEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_API_TOKEN_ENABLED);
    }

    /**
     * Get how long an API token of an admin user that single sign-on manages is valid, in minutes.
     *
     * A value under 1, such as a value set outside the admin, becomes 1. If the admin token lifetime of Magento is
     * shorter, the token expires at the end of that lifetime.
     */
    public function getApiTokenLifetime(): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_API_TOKEN_LIFETIME));
    }

    /**
     * Get the lifetime of a change log: 0, or at least the minimum.
     *
     * @param string $path
     */
    private function getChangeLogLifetime(string $path): int
    {
        $days = (int)$this->scopeConfig->getValue($path);

        return $days <= 0 ? 0 : max($days, ChangeLogLifetime::MIN_DAYS);
    }
}

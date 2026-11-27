<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * SSO login attempt.
 *
 * @api
 */
interface LoginLogInterface
{
    public const string LOG_ID = 'log_id';
    public const string PROVIDER_ID = 'provider_id';
    public const string ADMIN_USER_ID = 'admin_user_id';
    public const string NAME_ID = 'name_id';
    public const string EMAIL = 'email';
    public const string STATUS = 'status';
    public const string FAILURE_REASON = 'failure_reason';
    public const string IP_ADDRESS = 'ip_address';
    public const string USER_AGENT = 'user_agent';
    public const string IS_TEST = 'is_test';
    public const string IS_REAUTH = 'is_reauth';
    public const string CREATED_AT = 'created_at';

    public const string STATUS_SUCCESS = 'success';
    public const string STATUS_FAILURE = 'failure';

    /**
     * Get the log ID.
     */
    public function getLogId(): ?int;

    /**
     * Set the log ID.
     *
     * @param int|null $logId
     * @return $this
     */
    public function setLogId(?int $logId): static;

    /**
     * Get the provider ID.
     */
    public function getProviderId(): ?int;

    /**
     * Set the provider ID.
     *
     * @param int|null $providerId
     * @return $this
     */
    public function setProviderId(?int $providerId): static;

    /**
     * Get the admin user ID.
     */
    public function getAdminUserId(): ?int;

    /**
     * Set the admin user ID.
     *
     * @param int|null $adminUserId
     * @return $this
     */
    public function setAdminUserId(?int $adminUserId): static;

    /**
     * Get the SAML NameID.
     */
    public function getNameId(): ?string;

    /**
     * Set the SAML NameID.
     *
     * @param string|null $nameId
     * @return $this
     */
    public function setNameId(?string $nameId): static;

    /**
     * Get the email address that the IdP sent.
     */
    public function getEmail(): ?string;

    /**
     * Set the email address that the IdP sent.
     *
     * @param string|null $email
     * @return $this
     */
    public function setEmail(?string $email): static;

    /**
     * Get the status.
     */
    public function getStatus(): ?string;

    /**
     * Set the status.
     *
     * @param string $status
     * @return $this
     */
    public function setStatus(string $status): static;

    /**
     * Get the failure reason.
     */
    public function getFailureReason(): ?string;

    /**
     * Set the failure reason.
     *
     * @param string|null $failureReason
     * @return $this
     */
    public function setFailureReason(?string $failureReason): static;

    /**
     * Get the remote IP address.
     */
    public function getIpAddress(): ?string;

    /**
     * Set the remote IP address.
     *
     * @param string|null $ipAddress
     * @return $this
     */
    public function setIpAddress(?string $ipAddress): static;

    /**
     * Get the user agent.
     */
    public function getUserAgent(): ?string;

    /**
     * Set the user agent.
     *
     * @param string|null $userAgent
     * @return $this
     */
    public function setUserAgent(?string $userAgent): static;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Tell if the attempt is a test of the provider. A test logs nobody in.
     */
    public function isTest(): bool;

    /**
     * Set if the attempt is a test of the provider.
     *
     * @param bool $isTest
     * @return $this
     */
    public function setIsTest(bool $isTest): static;

    /**
     * Tell if the attempt is a re-authentication of a logged in user. A re-authentication logs nobody in.
     */
    public function isReauth(): bool;

    /**
     * Set if the attempt is a re-authentication of a logged in user.
     *
     * @param bool $isReauth
     * @return $this
     */
    public function setIsReauth(bool $isReauth): static;
}

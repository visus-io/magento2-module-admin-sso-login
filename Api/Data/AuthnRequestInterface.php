<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * SAML AuthnRequest that waits for a response.
 *
 * @api
 */
interface AuthnRequestInterface
{
    public const string REQUEST_ID = 'request_id';
    public const string PROVIDER_ID = 'provider_id';
    public const string RELAY_STATE = 'relay_state';
    public const string CREATED_AT = 'created_at';
    public const string EXPIRES_AT = 'expires_at';
    public const string TEST_ADMIN_USER_ID = 'test_admin_user_id';
    public const string REAUTH_ADMIN_USER_ID = 'reauth_admin_user_id';

    /**
     * Get the AuthnRequest ID.
     */
    public function getRequestId(): ?string;

    /**
     * Set the AuthnRequest ID.
     *
     * @param string $requestId
     * @return $this
     */
    public function setRequestId(string $requestId): static;

    /**
     * Get the provider ID.
     */
    public function getProviderId(): ?int;

    /**
     * Set the provider ID.
     *
     * @param int $providerId
     * @return $this
     */
    public function setProviderId(int $providerId): static;

    /**
     * Get the relay state of the request.
     *
     * The module does not use it yet: it records no relay state, and the ACS ignores the posted RelayState. A login
     * always goes to the admin start page.
     */
    public function getRelayState(): ?string;

    /**
     * Set the relay state of the request. The module does not use it yet.
     *
     * @param string|null $relayState
     * @return $this
     */
    public function setRelayState(?string $relayState): static;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Get the expiry time in UTC.
     */
    public function getExpiresAt(): ?string;

    /**
     * Set the expiry time in UTC, in the format Y-m-d H:i:s.
     *
     * @param string $expiresAt
     * @return $this
     */
    public function setExpiresAt(string $expiresAt): static;

    /**
     * Get the admin user who tests the provider with this request.
     *
     * A test request logs nobody in. Its response only shows the tester the data that the provider sent.
     *
     * @return int|null Null for a login request
     */
    public function getTestAdminUserId(): ?int;

    /**
     * Set the admin user who tests the provider with this request.
     *
     * @param int|null $adminUserId Null for a login request
     * @return $this
     */
    public function setTestAdminUserId(?int $adminUserId): static;

    /**
     * Get the logged in admin user who verifies their identity again with this request.
     *
     * A re-authentication logs nobody in. Its response lets the admin session of the user pass an identity check.
     *
     * @return int|null Null for a login or a test request
     */
    public function getReauthAdminUserId(): ?int;

    /**
     * Set the logged in admin user who verifies their identity again with this request.
     *
     * @param int|null $adminUserId Null for a login or a test request
     * @return $this
     */
    public function setReauthAdminUserId(?int $adminUserId): static;
}

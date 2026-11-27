<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * Link between a SAML NameID and an admin user.
 *
 * @api
 */
interface IdentityInterface
{
    public const string IDENTITY_ID = 'identity_id';
    public const string PROVIDER_ID = 'provider_id';
    public const string ADMIN_USER_ID = 'admin_user_id';
    public const string NAME_ID = 'name_id';
    public const string NAME_ID_HASH = 'name_id_hash';
    public const string EMAIL = 'email';
    public const string ATTRIBUTES = 'attributes';
    public const string LAST_LOGIN_AT = 'last_login_at';
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';

    /**
     * Get the identity ID.
     */
    public function getIdentityId(): ?int;

    /**
     * Set the identity ID.
     *
     * @param int|null $identityId
     * @return $this
     */
    public function setIdentityId(?int $identityId): static;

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
     * Get the admin user ID.
     */
    public function getAdminUserId(): ?int;

    /**
     * Set the admin user ID.
     *
     * @param int $adminUserId
     * @return $this
     */
    public function setAdminUserId(int $adminUserId): static;

    /**
     * Get the SAML NameID.
     */
    public function getNameId(): ?string;

    /**
     * Set the SAML NameID.
     *
     * The resource model calculates the NameID hash from this value on save.
     *
     * @param string $nameId
     * @return $this
     */
    public function setNameId(string $nameId): static;

    /**
     * Get the SHA-256 hash of the NameID.
     *
     * The resource model sets the hash when it saves or loads the identity.
     */
    public function getNameIdHash(): ?string;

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
     * Get the values of the custom attributes that the IdP sent at the last login.
     *
     * @return array<string,string[]> The values of each custom attribute code
     */
    public function getAttributes(): array;

    /**
     * Set the values of the custom attributes that the IdP sent.
     *
     * @param array<string,string[]> $attributes The values of each custom attribute code
     * @return $this
     */
    public function setAttributes(array $attributes): static;

    /**
     * Get the time of the last SSO login.
     */
    public function getLastLoginAt(): ?string;

    /**
     * Set the time of the last SSO login.
     *
     * @param string|null $lastLoginAt
     * @return $this
     */
    public function setLastLoginAt(?string $lastLoginAt): static;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Get the time of the last update.
     */
    public function getUpdatedAt(): ?string;
}

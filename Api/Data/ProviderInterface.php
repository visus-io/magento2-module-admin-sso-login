<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * SAML identity provider.
 *
 * @api
 */
interface ProviderInterface
{
    public const string PROVIDER_ID = 'provider_id';
    public const string CODE = 'code';
    public const string NAME = 'name';
    public const string IS_ACTIVE = 'is_active';
    public const string IDP_ENTITY_ID = 'idp_entity_id';
    public const string IDP_SSO_URL = 'idp_sso_url';
    public const string IDP_X509_CERT = 'idp_x509_cert';
    public const string NAME_ID_FORMAT = 'name_id_format';
    public const string AUTO_PROVISION = 'auto_provision';
    public const string DEFAULT_ROLE_ID = 'default_role_id';
    public const string SETTINGS = 'settings';
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';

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
     * Get the provider code.
     */
    public function getCode(): ?string;

    /**
     * Set the provider code.
     *
     * @param string $code
     * @return $this
     */
    public function setCode(string $code): static;

    /**
     * Get the display name.
     */
    public function getName(): ?string;

    /**
     * Set the display name.
     *
     * @param string $name
     * @return $this
     */
    public function setName(string $name): static;

    /**
     * Tell if the provider is active.
     */
    public function isActive(): bool;

    /**
     * Set if the provider is active.
     *
     * @param bool $isActive
     * @return $this
     */
    public function setIsActive(bool $isActive): static;

    /**
     * Get the IdP entity ID.
     */
    public function getIdpEntityId(): ?string;

    /**
     * Set the IdP entity ID.
     *
     * @param string|null $idpEntityId
     * @return $this
     */
    public function setIdpEntityId(?string $idpEntityId): static;

    /**
     * Get the IdP single sign-on URL.
     */
    public function getIdpSsoUrl(): ?string;

    /**
     * Set the IdP single sign-on URL.
     *
     * @param string|null $idpSsoUrl
     * @return $this
     */
    public function setIdpSsoUrl(?string $idpSsoUrl): static;

    /**
     * Get the IdP signing certificates in PEM format.
     */
    public function getIdpX509Cert(): ?string;

    /**
     * Set the IdP signing certificates in PEM format.
     *
     * @param string|null $idpX509Cert
     * @return $this
     */
    public function setIdpX509Cert(?string $idpX509Cert): static;

    /**
     * Get the NameID format that the SP requests.
     */
    public function getNameIdFormat(): ?string;

    /**
     * Set the NameID format that the SP requests.
     *
     * @param string|null $nameIdFormat
     * @return $this
     */
    public function setNameIdFormat(?string $nameIdFormat): static;

    /**
     * Tell if the first login creates the admin user.
     */
    public function isAutoProvision(): bool;

    /**
     * Set if the first login creates the admin user.
     *
     * @param bool $autoProvision
     * @return $this
     */
    public function setAutoProvision(bool $autoProvision): static;

    /**
     * Get the role for provisioned users.
     *
     * The module gives this role to a user that it creates and that matches no role rule. When the role mapping updates
     * the role at each login, an existing user that matches no rule also receives this role at each login. When the
     * role mapping denies the users that match no rule, nobody receives this role.
     */
    public function getDefaultRoleId(): ?int;

    /**
     * Set the role for provisioned users.
     *
     * @param int|null $defaultRoleId
     * @return $this
     */
    public function setDefaultRoleId(?int $defaultRoleId): static;

    /**
     * Get the settings of the provider.
     *
     * These are the attribute mapping, the custom attributes, the role mapping, the signing options and the requested
     * authentication context. Settings::normalize() gives their shape.
     *
     * @return array<string,mixed>
     */
    public function getSettings(): array;

    /**
     * Set the settings. See getSettings().
     *
     * @param array<string,mixed> $settings
     * @return $this
     */
    public function setSettings(array $settings): static;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Get the time of the last update.
     */
    public function getUpdatedAt(): ?string;
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * Email domain whose admin users must log in through one SSO provider.
 *
 * The domain counts only after a DNS TXT record on it proves that its owner set it up. The record value is
 * TXT_RECORD_KEY, "=", then the verification key of the domain.
 *
 * @api
 */
interface DomainInterface
{
    public const string DOMAIN_ID = 'domain_id';
    public const string PROVIDER_ID = 'provider_id';
    public const string DOMAIN = 'domain';
    public const string VERIFICATION_KEY = 'verification_key';
    public const string IS_VERIFIED = 'is_verified';
    public const string VERIFIED_AT = 'verified_at';
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';

    /**
     * The name before the "=" in the value of the TXT record that proves the ownership of the domain.
     */
    public const string TXT_RECORD_KEY = 'visus-admin-sso-verification';

    /**
     * Get the domain ID.
     */
    public function getDomainId(): ?int;

    /**
     * Set the domain ID.
     *
     * @param int|null $domainId
     * @return $this
     */
    public function setDomainId(?int $domainId): static;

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
     * Get the email domain.
     */
    public function getDomain(): ?string;

    /**
     * Set the email domain.
     *
     * The repository normalizes the value on save, for example "@Example.COM." becomes "example.com".
     *
     * @param string $domain
     * @return $this
     */
    public function setDomain(string $domain): static;

    /**
     * Get the decrypted verification key.
     *
     * The repository creates the key on the first save.
     *
     * @return string|null Null when the domain has no key, or when the key cannot be decrypted
     */
    public function getVerificationKey(): ?string;

    /**
     * Get the value of the TXT record that proves the ownership of the domain.
     *
     * @return string|null Null when the domain has no usable verification key
     */
    public function getVerificationRecord(): ?string;

    /**
     * Tell if the TXT record proved the ownership of the domain on the last check.
     */
    public function isVerified(): bool;

    /**
     * Get the time when the domain became verified, in UTC.
     *
     * @return string|null Null when the domain is not verified
     */
    public function getVerifiedAt(): ?string;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Get the time of the last update.
     */
    public function getUpdatedAt(): ?string;
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * Service provider key pair that signs the authentication requests and decrypts the SAML assertions.
 *
 * The SP metadata lists the certificate, so the IdP can check the signatures and encrypt for the key.
 *
 * @api
 */
interface ServiceProviderKeyInterface
{
    public const string KEY_ID = 'key_id';
    public const string X509_CERT = 'x509_cert';
    public const string PRIVATE_KEY = 'private_key';
    public const string IS_ACTIVE = 'is_active';
    public const string EXPIRES_AT = 'expires_at';
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';

    /**
     * Get the key ID.
     */
    public function getKeyId(): ?int;

    /**
     * Set the key ID.
     *
     * @param int|null $keyId
     * @return $this
     */
    public function setKeyId(?int $keyId): static;

    /**
     * Get the SP certificate in PEM format.
     */
    public function getX509Cert(): ?string;

    /**
     * Set the SP certificate in PEM format.
     *
     * The expiry time follows the certificate.
     *
     * @param string $x509Cert
     * @return $this
     */
    public function setX509Cert(string $x509Cert): static;

    /**
     * Get the decrypted SP private key in PEM format.
     */
    public function getPrivateKey(): ?string;

    /**
     * Set the SP private key in PEM format.
     *
     * The model encrypts the key before storage.
     *
     * @param string $privateKey
     * @return $this
     */
    public function setPrivateKey(#[\SensitiveParameter] string $privateKey): static;

    /**
     * Tell if the key is active.
     *
     * An active key decrypts assertions, also after its certificate expires. It signs requests only until then.
     */
    public function isActive(): bool;

    /**
     * Set if the key is active.
     *
     * @param bool $isActive
     * @return $this
     */
    public function setIsActive(bool $isActive): static;

    /**
     * Get the time when the certificate expires.
     *
     * @return string|null The UTC time in Y-m-d H:i:s format. Null if the module cannot parse a certificate.
     */
    public function getExpiresAt(): ?string;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;

    /**
     * Get the time of the last update.
     */
    public function getUpdatedAt(): ?string;
}

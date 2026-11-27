<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Chooses the service provider key that signs the authentication requests.
 *
 * The oldest active key that has not expired signs. The SP metadata lists all of these keys, so the identity provider
 * receives a new key while the old key still signs. The new key signs only when the old key expires or becomes
 * inactive. If the newest key signs, the IdP refuses all requests until it has the new metadata.
 */
readonly class RequestSigningKey
{
    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     */
    public function __construct(
        private ServiceProviderKeyRepositoryInterface $keyRepository
    ) {
    }

    /**
     * Get the key that signs the requests.
     *
     * @return ServiceProviderKeyInterface|null Null when no active key has a certificate that has not expired
     */
    public function get(): ?ServiceProviderKeyInterface
    {
        $keys = $this->keyRepository->getSigningList();

        // The list is newest first.
        return $keys === [] ? null : $keys[array_key_last($keys)];
    }

    /**
     * Get the OpenSSL type of a key, from its certificate.
     *
     * @param ServiceProviderKeyInterface $key
     * @return int|null OPENSSL_KEYTYPE_RSA or OPENSSL_KEYTYPE_EC, or null when the certificate does not parse
     */
    public function getKeyType(ServiceProviderKeyInterface $key): ?int
    {
        $publicKey = openssl_pkey_get_public((string)$key->getX509Cert());
        $details = $publicKey === false ? false : openssl_pkey_get_details($publicKey);

        // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
        while (openssl_error_string() !== false) {
            continue;
        }

        return $details === false ? null : $details['type'];
    }
}

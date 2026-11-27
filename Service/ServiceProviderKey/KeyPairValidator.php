<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Framework\Phrase;
use OpenSSLAsymmetricKey;

/**
 * Checks a certificate and a private key that an admin brings for the service provider.
 *
 * The key must be an RSA key of at least 2048 bits. The module refuses EC keys, because the identity providers do not
 * accept ECDSA signatures, and an EC key cannot decrypt assertions.
 */
readonly class KeyPairValidator
{
    public const int MIN_RSA_BITS = 2048;

    /**
     * Get the problems of a key pair.
     *
     * @param string $certificate The certificate in PEM format
     * @param string $privateKey The private key in PEM format, without a passphrase
     * @return Phrase[] Empty when the pair is valid
     */
    public function validate(string $certificate, #[\SensitiveParameter] string $privateKey): array
    {
        $errors = [];

        // openssl_x509_read() gives a warning for a certificate that does not parse.
        $details = openssl_x509_parse($certificate);
        $x509 = $details === false ? false : openssl_x509_read($certificate);
        if ($x509 === false) {
            $errors[] = __('The certificate is not a valid X.509 certificate in PEM format.');
        }

        $key = openssl_pkey_get_private($privateKey);
        if ($key === false) {
            $errors[] = __('The private key is not a valid private key in PEM format, or it has a passphrase.');
        }

        if ($key !== false && !$this->isStrongKey($key)) {
            $errors[] = __('The private key must be an RSA key of at least %1 bits.', self::MIN_RSA_BITS);
        }

        if ($x509 !== false && $key !== false && !openssl_x509_check_private_key($x509, $key)) {
            $errors[] = __('The private key does not belong to the certificate.');
        }

        if (is_array($details) && (int)$details['validTo_time_t'] <= time()) {
            $errors[] = __('The certificate has expired.');
        }

        // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
        while (openssl_error_string() !== false) {
            continue;
        }

        return $errors;
    }

    /**
     * Tell if a key is an RSA key of a sufficient size.
     *
     * @param OpenSSLAsymmetricKey $key
     */
    private function isStrongKey(OpenSSLAsymmetricKey $key): bool
    {
        $details = openssl_pkey_get_details($key);
        if (!is_array($details)) {
            return false;
        }

        return ($details['type'] ?? null) === OPENSSL_KEYTYPE_RSA && (int)$details['bits'] >= self::MIN_RSA_BITS;
    }
}

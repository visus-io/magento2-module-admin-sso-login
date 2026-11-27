<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service;

/**
 * Describes X.509 certificates without showing their text.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CertificateFormatter
{
    private const string CERTIFICATE_PATTERN = '/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s';

    /**
     * Replace each certificate with its SHA-256 fingerprint, its subject and its expiry date.
     *
     * The result never contains the text of the value.
     *
     * @param string $value One or more certificates in PEM format
     */
    public function format(string $value): string
    {
        return $this->describe($value, function (string $fingerprint, string $pem): string {
            $details = openssl_x509_parse($pem);
            if ($details === false) {
                return (string)__('SHA-256 %1 (unreadable certificate)', $fingerprint);
            }

            return (string)__(
                'SHA-256 %1 (%2, expires %3)',
                $fingerprint,
                $this->getSubject($details),
                gmdate('Y-m-d', (int)$details['validTo_time_t'])
            );
        });
    }

    /**
     * Replace each certificate with its SHA-256 fingerprint only.
     *
     * The result never contains the text of the value.
     *
     * @param string $value One or more certificates in PEM format
     */
    public function formatFingerprint(string $value): string
    {
        return $this->describe(
            $value,
            static fn (string $fingerprint): string => (string)__('SHA-256 %1', $fingerprint)
        );
    }

    /**
     * Describe each certificate of a value, and join the descriptions.
     *
     * @param string $value One or more certificates in PEM format
     * @param callable(string,string):string $describe Gets the fingerprint and the PEM block of a certificate
     */
    private function describe(string $value, callable $describe): string
    {
        if (!preg_match_all(self::CERTIFICATE_PATTERN, $value, $matches, PREG_SET_ORDER)) {
            return (string)__('Unreadable certificate');
        }

        $certificates = [];
        foreach ($matches as [$pem, $body]) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            $der = base64_decode((string)preg_replace('/\s+/', '', $body), true);
            if ($der === false || $der === '') {
                $certificates[] = (string)__('Unreadable certificate');
                continue;
            }

            $certificates[] = $describe(implode(':', str_split(strtoupper(hash('sha256', $der)), 2)), $pem);
        }

        return implode('; ', $certificates);
    }

    /**
     * Get the PEM blocks of the certificates in a value.
     *
     * @param string $value One or more certificates in PEM format
     * @return string[]
     */
    public function split(string $value): array
    {
        preg_match_all(self::CERTIFICATE_PATTERN, $value, $matches);

        return $matches[0];
    }

    /**
     * Tell if a certificate carries an RSA key.
     *
     * The identity providers do not support ECDSA, so the module accepts only RSA certificates.
     *
     * @param string $pem One certificate in PEM format
     * @return bool False when the key is not an RSA key, or when the certificate does not parse
     */
    public function isRsa(string $pem): bool
    {
        // openssl_pkey_get_public() gives a warning for a certificate that does not parse.
        $publicKey = openssl_x509_parse($pem) === false ? false : openssl_pkey_get_public($pem);
        $details = $publicKey === false ? false : openssl_pkey_get_details($publicKey);

        // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
        while (openssl_error_string() !== false) {
            continue;
        }

        return is_array($details) && ($details['type'] ?? null) === OPENSSL_KEYTYPE_RSA;
    }

    /**
     * Get the common name of the certificate subject, or the full subject if there is no common name.
     *
     * @param array<string,mixed> $details The result of openssl_x509_parse()
     */
    private function getSubject(array $details): string
    {
        $commonName = $details['subject']['CN'] ?? null;
        if (is_array($commonName)) {
            $commonName = reset($commonName);
        }

        return $commonName === null || $commonName === false
            ? (string)($details['name'] ?? '')
            : 'CN=' . $commonName;
    }
}

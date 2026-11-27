<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml;

use RuntimeException;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;

/**
 * Encodes a SAML request for the HTTP-Redirect binding.
 *
 * The binding deflates the document into the query string of the destination. With a key, the binding signs the query
 * string, and the document stays unsigned.
 */
readonly class RedirectBinding
{
    public const string REQUEST_PARAM = 'SAMLRequest';
    public const string RELAY_STATE_PARAM = 'RelayState';
    public const string SIG_ALG_PARAM = 'SigAlg';
    public const string SIGNATURE_PARAM = 'Signature';

    /**
     * Get the URL that sends a request to the identity provider.
     *
     * @param string $destination The SSO URL of the IdP, which may already have a query string
     * @param string $xml The request document
     * @param string|null $relayState
     * @param string|null $privateKey The key that signs the query string, in PEM format, or null to not sign
     * @param SignatureAlgorithm $algorithm
     * @throws RuntimeException When the module cannot sign the query string
     */
    public function getUrl(
        string $destination,
        string $xml,
        ?string $relayState = null,
        ?string $privateKey = null,
        SignatureAlgorithm $algorithm = SignatureAlgorithm::RsaSha256
    ): string {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $query = self::REQUEST_PARAM . '=' . urlencode(base64_encode((string)gzdeflate($xml)));
        if ($relayState !== null) {
            $query .= '&' . self::RELAY_STATE_PARAM . '=' . urlencode($relayState);
        }

        if ($privateKey !== null) {
            $query .= '&' . self::SIG_ALG_PARAM . '=' . urlencode($algorithm->value);
            $query .= '&' . self::SIGNATURE_PARAM . '=' . urlencode(base64_encode(
                $this->sign($query, $privateKey, $algorithm)
            ));
        }

        return $destination . (str_contains($destination, '?') ? '&' : '?') . $query;
    }

    /**
     * Sign a query string.
     *
     * @param string $query
     * @param string $privateKey
     * @param SignatureAlgorithm $algorithm
     * @throws RuntimeException When the key is not an RSA key, or cannot sign
     */
    private function sign(
        string $query,
        #[\SensitiveParameter] string $privateKey,
        SignatureAlgorithm $algorithm
    ): string {
        try {
            $key = openssl_pkey_get_private($privateKey);
            $details = $key === false ? false : openssl_pkey_get_details($key);
            if ($details === false) {
                throw new RuntimeException('The module cannot read the service provider key.');
            }

            // A key that the module added before it accepted only RSA keys can be an EC key. OpenSSL then signs with
            // this key under an RSA algorithm name, and the IdP refuses the result.
            if ($details['type'] !== OPENSSL_KEYTYPE_RSA) {
                throw new RuntimeException(
                    'The service provider key is not an RSA key. The module does not support ECDSA.'
                );
            }

            if (!openssl_sign($query, $signature, $key, $algorithm->getOpensslAlgorithm())) {
                throw new RuntimeException('The module cannot sign the SAML request with the service provider key.');
            }
        } finally {
            // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
            while (openssl_error_string() !== false) {
                continue;
            }
        }

        return $signature;
    }
}

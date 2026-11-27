<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

/**
 * Creates the self-signed certificates and keys of tests.
 */
class KeyPair
{
    /**
     * Create a self-signed certificate and its key.
     *
     * @param string $commonName
     * @param bool $ec Create an EC key, which the module refuses, instead of an RSA key
     * @return array{string,string} The certificate and the private key in PEM format
     */
    public static function create(string $commonName = 'idp.example.com', bool $ec = false): array
    {
        $key = openssl_pkey_new($ec
            ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => $commonName], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $privateKey);

        return [$certificate, $privateKey];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyPairValidator;

class KeyPairValidatorTest extends TestCase
{
    /**
     * @var KeyPairValidator
     */
    private KeyPairValidator $validator;

    #[\Override]
    protected function setUp(): void
    {
        $this->validator = new KeyPairValidator();
    }

    public function testMatchingPairHasNoErrors(): void
    {
        [$certificate, $key] = $this->createPair(30);

        $this->assertSame([], $this->validator->validate($certificate, $key));
    }

    public function testKeyOfOtherCertificateIsRejected(): void
    {
        [$certificate] = $this->createPair(30);
        [, $otherKey] = $this->createPair(30);

        $errors = $this->validator->validate($certificate, $otherKey);

        $this->assertCount(1, $errors);
        $this->assertSame('The private key does not belong to the certificate.', (string)$errors[0]);
    }

    public function testExpiredCertificateIsRejected(): void
    {
        [$certificate, $key] = $this->createPair(0);

        $errors = $this->validator->validate($certificate, $key);

        $this->assertCount(1, $errors);
        $this->assertSame('The certificate has expired.', (string)$errors[0]);
    }

    public function testTextThatIsNotPemIsRejectedWithoutWarning(): void
    {
        $errors = $this->validator->validate(
            "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----",
            'not a key'
        );

        $this->assertCount(2, $errors);
        $this->assertStringContainsString('not a valid X.509 certificate', (string)$errors[0]);
        $this->assertStringContainsString('not a valid private key', (string)$errors[1]);
    }

    public function testWeakRsaKeyIsRejected(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]);
        $request = openssl_csr_new(['commonName' => 'sp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $privateKey);

        $errors = $this->validator->validate($certificate, $privateKey);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('RSA key of at least 2048 bits', (string)$errors[0]);
    }

    public function testEcKeyIsRejected(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = openssl_csr_new(['commonName' => 'sp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $privateKey);

        $errors = $this->validator->validate($certificate, $privateKey);

        $this->assertCount(1, $errors);
        $this->assertSame('The private key must be an RSA key of at least 2048 bits.', (string)$errors[0]);
    }

    public function testEncryptedKeyIsRejected(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'sp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $encrypted, 'secret');

        $errors = $this->validator->validate($certificate, $encrypted);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('has a passphrase', (string)$errors[0]);
    }

    /**
     * Create a key and its self-signed certificate.
     *
     * @param int $days The validity of the certificate. 0 gives a certificate that expires immediately.
     * @return array{string,string} The certificate and the key in PEM format
     */
    private function createPair(int $days): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'sp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, $days, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $privateKey);

        return [$certificate, $privateKey];
    }
}

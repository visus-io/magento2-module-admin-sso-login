<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\CertificateFormatter;

class CertificateFormatterTest extends TestCase
{
    /**
     * @var CertificateFormatter
     */
    private CertificateFormatter $formatter;

    #[\Override]
    protected function setUp(): void
    {
        $this->formatter = new CertificateFormatter();
    }

    public function testFormatReplacesCertificateWithFingerprintSubjectAndExpiry(): void
    {
        $pem = $this->createCertificate('idp.example.com');
        $fingerprint = implode(':', str_split(strtoupper(openssl_x509_fingerprint($pem, 'sha256')), 2));
        $expiry = gmdate('Y-m-d', openssl_x509_parse($pem)['validTo_time_t']);

        $this->assertSame(
            "SHA-256 $fingerprint (CN=idp.example.com, expires $expiry)",
            $this->formatter->format($pem)
        );
    }

    public function testFormatListsEachCertificateOfBundle(): void
    {
        $first = $this->createCertificate('first.example.com');
        $second = $this->createCertificate('second.example.com');

        $result = $this->formatter->format($first . "\n" . $second);

        $this->assertSame(2, substr_count($result, 'SHA-256 '));
        $this->assertStringContainsString('CN=first.example.com', $result);
        $this->assertStringContainsString('; SHA-256 ', $result);
        $this->assertStringContainsString('CN=second.example.com', $result);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $result);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function unreadableProvider(): array
    {
        return [
            'format of text that is not a certificate' => ['format', 'secret text'],
            'format of body that is not base64' => [
                'format',
                "-----BEGIN CERTIFICATE-----\nnot base64!\n-----END CERTIFICATE-----",
            ],
            'fingerprint of text that is not a certificate' => ['formatFingerprint', 'secret text'],
        ];
    }

    /**
     * @param string $method
     * @param string $input
     */
    #[DataProvider('unreadableProvider')]
    public function testUnreadableInputIsNotShown(string $method, string $input): void
    {
        $this->assertSame('Unreadable certificate', $this->formatter->$method($input));
    }

    public function testFormatShowsFingerprintOfCertificateThatDoesNotParse(): void
    {
        $pem = "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----";
        $fingerprint = implode(':', str_split(strtoupper(hash('sha256', "\0\0\0")), 2));

        $this->assertSame("SHA-256 $fingerprint (unreadable certificate)", $this->formatter->format($pem));
    }

    public function testFormatFingerprintShowsOnlyTheFingerprintOfEachCertificate(): void
    {
        $first = $this->createCertificate('first.example.com');
        $second = $this->createCertificate('second.example.com');
        $fingerprints = array_map(
            static fn (string $pem): string => implode(
                ':',
                str_split(strtoupper(openssl_x509_fingerprint($pem, 'sha256')), 2)
            ),
            [$first, $second]
        );

        $this->assertSame(
            "SHA-256 $fingerprints[0]; SHA-256 $fingerprints[1]",
            $this->formatter->formatFingerprint($first . "\n" . $second)
        );
    }

    public function testSplitReturnsEachPemBlock(): void
    {
        $first = $this->createCertificate('first.example.com');
        $second = $this->createCertificate('second.example.com');

        $this->assertSame(
            [trim($first), trim($second)],
            $this->formatter->split("junk\n" . $first . "\n" . $second)
        );
    }

    public function testSplitReturnsNothingForTextWithoutCertificate(): void
    {
        $this->assertSame([], $this->formatter->split('secret text'));
    }

    /**
     * Create a self-signed certificate.
     *
     * @param string $commonName
     * @return string The certificate in PEM format
     */
    private function createCertificate(string $commonName): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = openssl_csr_new(['commonName' => $commonName], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $pem);

        return $pem;
    }
}

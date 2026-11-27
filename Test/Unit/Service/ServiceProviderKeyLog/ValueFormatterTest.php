<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKeyLog;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\ServiceProviderKeyLog\ValueFormatter;

class ValueFormatterTest extends TestCase
{
    /**
     * @var ValueFormatter
     */
    private ValueFormatter $formatter;

    #[\Override]
    protected function setUp(): void
    {
        $certificateFormatter = $this->createStub(CertificateFormatter::class);
        $certificateFormatter->method('format')->willReturn('SHA-256 AB:CD (CN=sp.example.com, expires 2029-01-01)');

        $this->formatter = new ValueFormatter($certificateFormatter);
    }

    /**
     * @return array<string,array{string,string|null,string|null}>
     */
    public static function formatProvider(): array
    {
        $digest = hash('sha256', 'ciphertext');

        return [
            'null certificate' => ['x509_cert', null, null],
            'null private key' => ['private_key', null, null],
            'certificate is described without its text' => [
                'x509_cert',
                "-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----",
                'SHA-256 AB:CD (CN=sp.example.com, expires 2029-01-01)',
            ],
            'active' => ['is_active', '1', 'Yes'],
            'inactive' => ['is_active', '0', 'No'],
            'expiry is marked as UTC' => ['expires_at', '2029-01-01 00:00:00', '2029-01-01 00:00:00 UTC'],
            'private key shows the start of the digest' => [
                'private_key',
                $digest,
                'Encrypted key, SHA-256 ' . substr($digest, 0, 16) . '…',
            ],
        ];
    }

    /**
     * @param string $field
     * @param string|null $value
     * @param string|null $expected
     */
    #[DataProvider('formatProvider')]
    public function testFormat(string $field, ?string $value, ?string $expected): void
    {
        $this->assertSame($expected, $this->formatter->format($field, $value));
    }
}

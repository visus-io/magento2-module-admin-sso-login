<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;

class DomainNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function normalizeProvider(): array
    {
        return [
            'already normalized' => ['example.com', 'example.com'],
            'mixed case' => ['EU.Example.COM', 'eu.example.com'],
            'surrounding whitespace' => ["  example.com\n", 'example.com'],
            'leading at sign' => ['@example.com', 'example.com'],
            'trailing dot' => ['example.com.', 'example.com'],
            'everything' => [' @Example.Com. ', 'example.com'],
        ];
    }

    #[DataProvider('normalizeProvider')]
    public function testNormalize(string $domain, string $expected): void
    {
        $this->assertSame($expected, (new DomainNormalizer())->normalize($domain));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function validProvider(): array
    {
        return [
            'two labels' => ['example.com', true],
            'subdomain' => ['eu.example.com', true],
            'punycode' => ['mail.xn--bcher-kva.example', true],
            'empty' => ['', false],
            'single label' => ['localhost', false],
            'email address' => ['user@example.com', false],
            'space' => ['exa mple.com', false],
            'leading hyphen' => ['-example.com', false],
            'empty label' => ['example..com', false],
        ];
    }

    #[DataProvider('validProvider')]
    public function testIsValid(string $domain, bool $expected): void
    {
        $this->assertSame($expected, (new DomainNormalizer())->isValid($domain));
    }
}

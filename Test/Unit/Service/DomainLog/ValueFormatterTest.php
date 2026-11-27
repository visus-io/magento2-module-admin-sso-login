<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\DomainLog;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Source\ProviderOptions;
use Visus\AdminSsoLogin\Service\DomainLog\ValueFormatter;

class ValueFormatterTest extends TestCase
{
    /**
     * @var ProviderOptions&Stub|ProviderOptions&MockObject
     */
    private ProviderOptions $providerOptions;

    /**
     * @var ValueFormatter|null
     */
    private ?ValueFormatter $formatter = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->providerOptions = $this->createStub(ProviderOptions::class);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ValueFormatter
     */
    private function formatter(): ValueFormatter
    {
        return $this->formatter ??= new ValueFormatter($this->providerOptions);
    }

    public function testFormatKeepsNull(): void
    {
        $this->providerOptions = $this->createMock(ProviderOptions::class);
        $this->providerOptions->expects($this->never())->method('toOptionArray');

        $this->assertNull($this->formatter()->format('domain', null));
        $this->assertNull($this->formatter()->format('provider_id', null));
    }

    /**
     * @return array<string,array{string,string,string}>
     */
    public static function formatProvider(): array
    {
        return [
            'domain' => ['domain', 'example.com', 'example.com'],
            'provider ID' => ['provider_id', '3', 'Okta (ID 3)'],
            'ID of provider that is gone' => ['provider_id', '9', 'ID 9'],
        ];
    }

    /**
     * @param string $field
     * @param string $value
     * @param string $expected
     */
    #[DataProvider('formatProvider')]
    public function testFormat(string $field, string $value, string $expected): void
    {
        $this->providerOptions->method('toOptionArray')->willReturn([['value' => 3, 'label' => 'Okta']]);

        $this->assertSame($expected, $this->formatter()->format($field, $value));
    }

    public function testFormatLoadsProvidersOnce(): void
    {
        $this->providerOptions = $this->createMock(ProviderOptions::class);
        $this->providerOptions->expects($this->once())
            ->method('toOptionArray')
            ->willReturn([['value' => 3, 'label' => 'Okta']]);

        $this->formatter()->format('provider_id', '3');
        $this->formatter()->format('provider_id', '9');
    }
}

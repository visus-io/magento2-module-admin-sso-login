<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Config;

class ConfigTest extends TestCase
{
    /**
     * @var ScopeConfigInterface&MockObject
     */
    private MockObject $scopeConfig;

    /**
     * @var Config
     */
    private Config $config;

    #[\Override]
    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);

        $this->config = new Config($this->scopeConfig);
    }

    /**
     * @param string $method
     * @param string $path
     * @param string|null $value
     * @param int $expected
     */
    #[DataProvider('getterProvider')]
    public function testGetLifetime(string $method, string $path, ?string $value, int $expected): void
    {
        $this->scopeConfig->method('getValue')
            ->with($path)
            ->willReturn($value);

        $this->assertSame($expected, $this->config->$method());
    }

    /**
     * @return array<string, array{string, string, string|null, int}>
     */
    public static function getterProvider(): array
    {
        $getters = [
            'login log' => ['getLoginLogLifetime', Config::XML_PATH_LOGIN_LOG_LIFETIME, self::lifetimeProvider()],
            'provider log' => [
                'getProviderLogLifetime',
                Config::XML_PATH_PROVIDER_LOG_LIFETIME,
                self::changeLogLifetimeProvider(),
            ],
            'domain log' => [
                'getDomainLogLifetime',
                Config::XML_PATH_DOMAIN_LOG_LIFETIME,
                self::changeLogLifetimeProvider(),
            ],
            'SP key log' => [
                'getSpKeyLogLifetime',
                Config::XML_PATH_SP_KEY_LOG_LIFETIME,
                self::changeLogLifetimeProvider(),
            ],
        ];

        $cases = [];
        foreach ($getters as $getter => [$method, $path, $values]) {
            foreach ($values as $name => [$value, $expected]) {
                $cases["$getter, $name"] = [$method, $path, $value, $expected];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function lifetimeProvider(): array
    {
        return [
            'configured' => ['365', 365],
            'zero' => ['0', 0],
            'empty' => ['', 0],
            'unset' => [null, 0],
            'negative' => ['-5', 0],
        ];
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function changeLogLifetimeProvider(): array
    {
        return self::lifetimeProvider() + [
            'shorter than the minimum' => ['1', 90],
        ];
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function warningDaysProvider(): array
    {
        return [
            'configured' => ['30', 30],
            'zero' => ['0', 1],
            'unset' => [null, 1],
            'negative' => ['-5', 1],
        ];
    }

    /**
     * @param string|null $value
     * @param int $expected
     */
    #[DataProvider('warningDaysProvider')]
    public function testGetSpKeyExpiryWarningDays(?string $value, int $expected): void
    {
        $this->scopeConfig->method('getValue')
            ->with(Config::XML_PATH_SP_KEY_EXPIRY_WARNING_DAYS)
            ->willReturn($value);

        $this->assertSame($expected, $this->config->getSpKeyExpiryWarningDays());
    }

    /**
     * @return array<string, array{string|null, string[]}>
     */
    public static function recipientsProvider(): array
    {
        return [
            'unset' => [null, []],
            'empty' => ['', []],
            'one' => ['ops@example.com', ['ops@example.com']],
            'several' => [
                " ops@example.com,security@example.com ;\nadmin@example.com, ",
                ['ops@example.com', 'security@example.com', 'admin@example.com'],
            ],
        ];
    }

    /**
     * @param string|null $value
     * @param string[] $expected
     */
    #[DataProvider('recipientsProvider')]
    public function testGetSpKeyExpiryEmailRecipients(?string $value, array $expected): void
    {
        $this->scopeConfig->method('getValue')
            ->with(Config::XML_PATH_SP_KEY_EXPIRY_EMAIL_RECIPIENTS)
            ->willReturn($value);

        $this->assertSame($expected, $this->config->getSpKeyExpiryEmailRecipients());
    }
}

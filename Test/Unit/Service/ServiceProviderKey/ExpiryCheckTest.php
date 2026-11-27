<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryCheck;

class ExpiryCheckTest extends TestCase
{
    private const int DAY = 86400;

    public function testNoActiveKeyGivesNoStatus(): void
    {
        $this->assertNull($this->createCheck([])->get());
    }

    public function testKeyOutsideTheWarningPeriodGivesNoStatus(): void
    {
        $this->assertNull($this->createCheck([$this->createKey(1, 31 * self::DAY + 60)])->get());
    }

    public function testKeyInsideTheWarningPeriodGivesTheDaysLeft(): void
    {
        $key = $this->createKey(1, 10 * self::DAY - 60);

        $status = $this->createCheck([$key])->get();

        $this->assertNotNull($status);
        $this->assertSame($key, $status->key);
        $this->assertSame(10, $status->daysLeft);
        $this->assertFalse($status->isExpired());
        $this->assertSame('formatted', $status->expiresAt);
        $this->assertSame('The SSO service provider certificate expires in 10 days', (string)$status->getTitle());
    }

    public function testExpiredKeyIsExpired(): void
    {
        $status = $this->createCheck([$this->createKey(1, -3 * self::DAY)])->get();

        $this->assertNotNull($status);
        $this->assertTrue($status->isExpired());
        $this->assertSame('The SSO service provider certificate has expired', (string)$status->getTitle());
    }

    public function testNewerKeyThatStaysValidReplacesTheExpiringKey(): void
    {
        $keys = [$this->createKey(2, 365 * self::DAY), $this->createKey(1, 2 * self::DAY)];

        $this->assertNull($this->createCheck($keys)->get());
    }

    public function testKeyThatExpiresLastIsReported(): void
    {
        $keys = [$this->createKey(1, -self::DAY), $this->createKey(2, 5 * self::DAY - 60)];

        $status = $this->createCheck($keys)->get();

        $this->assertNotNull($status);
        $this->assertSame(2, $status->key->getKeyId());
        $this->assertSame(5, $status->daysLeft);
    }

    /**
     * @param int $keyId
     * @param int $secondsLeft
     */
    private function createKey(int $keyId, int $secondsLeft): ServiceProviderKeyInterface
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getKeyId')->willReturn($keyId);
        $key->method('getExpiresAt')->willReturn(gmdate('Y-m-d H:i:s', time() + $secondsLeft));

        return $key;
    }

    /**
     * @param ServiceProviderKeyInterface[] $activeKeys
     */
    private function createCheck(array $activeKeys): ExpiryCheck
    {
        $keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getActiveList')->willReturn($activeKeys);

        $config = $this->createStub(Config::class);
        $config->method('getSpKeyExpiryWarningDays')->willReturn(30);

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturn('formatted');

        return new ExpiryCheck($keyRepository, $config, $timezone);
    }
}

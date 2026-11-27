<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Cron;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Exception\MailException;
use Magento\Framework\FlagManager;
use Magento\Framework\Notification\NotifierInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Cron\NotifySpKeyExpiry;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryCheck;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryMailer;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryStatus;

class NotifySpKeyExpiryTest extends TestCase
{
    private const string KEYS_URL = 'https://admin.example.com/keys';

    /**
     * @var ExpiryStatus|null
     */
    private ?ExpiryStatus $status = null;

    /**
     * @var string[]
     */
    private array $recipients = ['ops@example.com'];

    /**
     * @var mixed The data of the flag, as the flag manager keeps it between runs
     */
    private mixed $flagData = null;

    /**
     * @var NotifierInterface&MockObject
     */
    private MockObject $notifier;

    /**
     * @var ExpiryMailer&MockObject
     */
    private MockObject $mailer;

    /**
     * @var NotifySpKeyExpiry
     */
    private NotifySpKeyExpiry $cron;

    #[\Override]
    protected function setUp(): void
    {
        $expiryCheck = $this->createStub(ExpiryCheck::class);
        $expiryCheck->method('get')->willReturnCallback(fn (): ?ExpiryStatus => $this->status);

        $config = $this->createStub(Config::class);
        $config->method('getSpKeyExpiryWarningDays')->willReturn(30);
        $config->method('getSpKeyExpiryEmailRecipients')->willReturnCallback(fn (): array => $this->recipients);

        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')
            ->with(NotifySpKeyExpiry::FLAG_CODE)
            ->willReturnCallback(fn (): mixed => $this->flagData);
        $flagManager->method('saveFlag')
            ->willReturnCallback(function (string $code, mixed $value): bool {
                $this->flagData = $value;

                return true;
            });
        $this->notifier = $this->createMock(NotifierInterface::class);
        $this->mailer = $this->createMock(ExpiryMailer::class);

        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturn(self::KEYS_URL);

        $this->cron = new NotifySpKeyExpiry(
            $expiryCheck,
            $config,
            $flagManager,
            $this->notifier,
            $this->mailer,
            $backendUrl,
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testNothingHappensWithoutStatus(): void
    {
        $this->notifier->expects($this->never())->method($this->anything());
        $this->mailer->expects($this->never())->method('send');

        $this->cron->execute();
    }

    public function testSameMilestoneSendsNothingTwice(): void
    {
        $this->status = $this->createStatus(1, 20);
        $this->cron->execute();
        $this->status = $this->createStatus(1, 19);

        $this->notifier->expects($this->never())->method($this->anything());
        $this->mailer->expects($this->never())->method('send');

        $this->cron->execute();
    }

    public function testEachMilestoneSendsOnce(): void
    {
        $this->notifier->expects($this->exactly(3))->method('addMajor');
        $this->notifier->expects($this->once())->method('addCritical');
        $this->mailer->expects($this->exactly(4))->method('send');

        foreach ([20, 15, 7, 6, 1, 0, -1] as $daysLeft) {
            $this->status = $this->createStatus(1, $daysLeft);
            $this->cron->execute();
        }
    }

    public function testNewKeyStartsOver(): void
    {
        $this->status = $this->createStatus(1, 5);
        $this->cron->execute();
        $this->status = $this->createStatus(2, 5);

        $this->notifier->expects($this->once())->method('addMajor');
        $this->mailer->expects($this->once())->method('send');

        $this->cron->execute();
    }

    public function testWithoutRecipientsOnlyNotifies(): void
    {
        $this->status = $this->createStatus(1, 20);
        $this->recipients = [];

        $this->notifier->expects($this->once())->method('addMajor');
        $this->mailer->expects($this->never())->method('send');

        $this->cron->execute();
    }

    public function testFailedEmailIsRetriedWithoutNewNotification(): void
    {
        $this->status = $this->createStatus(1, 20);
        $this->mailer->expects($this->exactly(2))->method('send')
            ->willReturnOnConsecutiveCalls($this->throwException(new MailException(__('SMTP down'))), null);
        $this->notifier->expects($this->once())->method('addMajor');

        $this->cron->execute();
        $this->cron->execute();

        // The email went out on the second run, so a third run sends nothing.
        $this->cron->execute();
    }

    /**
     * @param int $keyId
     * @param int $daysLeft
     */
    private function createStatus(int $keyId, int $daysLeft): ExpiryStatus
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getKeyId')->willReturn($keyId);
        $key->method('getExpiresAt')->willReturn('2026-12-01 00:00:00');

        return new ExpiryStatus($key, $daysLeft, 'Dec 1, 2026');
    }
}

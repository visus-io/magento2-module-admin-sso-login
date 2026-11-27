<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\System\Message;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\System\Message\SpKeyExpiry;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryCheck;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryStatus;

class SpKeyExpiryTest extends TestCase
{
    public function testNoStatusIsNotDisplayed(): void
    {
        $this->assertFalse($this->createMessage(null)->isDisplayed());
    }

    public function testUserWithoutAccessToTheKeysDoesNotSeeIt(): void
    {
        $this->assertFalse($this->createMessage($this->createStatus(5), false)->isDisplayed());
    }

    public function testExpiringCertificateIsMajor(): void
    {
        $message = $this->createMessage($this->createStatus(5));

        $this->assertTrue($message->isDisplayed());
        $this->assertSame(MessageInterface::SEVERITY_MAJOR, $message->getSeverity());
        $this->assertStringContainsString('expires in 5 days', $message->getText());
        $this->assertStringContainsString('href="https://admin.example.com/keys"', $message->getText());
    }

    public function testExpiredCertificateIsCritical(): void
    {
        $message = $this->createMessage($this->createStatus(-1));

        $this->assertSame(MessageInterface::SEVERITY_CRITICAL, $message->getSeverity());
        $this->assertStringContainsString('has expired', $message->getText());
    }

    public function testIdentityChangesOnExpiry(): void
    {
        $this->assertNotSame(
            $this->createMessage($this->createStatus(5))->getIdentity(),
            $this->createMessage($this->createStatus(0))->getIdentity()
        );
    }

    public function testCheckRunsOnce(): void
    {
        $expiryCheck = $this->createMock(ExpiryCheck::class);
        $expiryCheck->expects($this->once())->method('get')->willReturn($this->createStatus(5));
        $message = $this->createMessage(null, true, $expiryCheck);

        $message->isDisplayed();
        $message->getText();
        $message->getSeverity();
        $message->getIdentity();
    }

    /**
     * @param int $daysLeft
     */
    private function createStatus(int $daysLeft): ExpiryStatus
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getKeyId')->willReturn(3);
        $key->method('getExpiresAt')->willReturn('2026-12-01 00:00:00');

        return new ExpiryStatus($key, $daysLeft, 'Dec 1, 2026');
    }

    /**
     * @param ExpiryStatus|null $status
     * @param bool $isAllowed
     * @param ExpiryCheck|null $expiryCheck
     */
    private function createMessage(
        ?ExpiryStatus $status,
        bool $isAllowed = true,
        ?ExpiryCheck $expiryCheck = null
    ): SpKeyExpiry {
        if ($expiryCheck === null) {
            $expiryCheck = $this->createStub(ExpiryCheck::class);
            $expiryCheck->method('get')->willReturn($status);
        }

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with('Visus_AdminSsoLogin::sp_key')->willReturn($isAllowed);

        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->method('getUrl')->with('visus_sso/spkey/index')->willReturn('https://admin.example.com/keys');

        return new SpKeyExpiry($expiryCheck, $authorization, $urlBuilder, new Escaper());
    }
}

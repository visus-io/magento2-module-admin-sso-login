<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Cron;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Mail\Template\TransportBuilderMock;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Cron\NotifySpKeyExpiry;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

#[AppArea('crontab')]
#[DbIsolation(true)]
class NotifySpKeyExpiryTest extends TestCase
{
    private const string TITLE = 'The SSO service provider certificate expires in 10 days';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        Bootstrap::getObjectManager()->get(FlagManager::class)->deleteFlag(NotifySpKeyExpiry::FLAG_CODE);
    }

    #[Config('admin/visus_sso/sp_key_expiry_warning_days', 30)]
    #[Config('admin/visus_sso/sp_key_expiry_email_recipients', 'ops@example.com')]
    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, ['expires_in' => 10 * 86400 - 60], 'key'),
    ]
    public function testExpiringCertificateIsNotifiedAndEmailedOnce(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');
        $cron = Bootstrap::getObjectManager()->create(NotifySpKeyExpiry::class);

        $cron->execute();

        $message = Bootstrap::getObjectManager()->get(TransportBuilderMock::class)->getSentMessage();
        $this->assertNotNull($message);
        $this->assertSame(self::TITLE, $message->getSubject());
        $this->assertSame('ops@example.com', $message->getTo()[0]->getEmail());
        $this->assertStringContainsString('key #' . $key->getKeyId(), $message->getBody()->bodyToString());
        $this->assertSame(1, $this->countNotifications());

        $cron->execute();

        $this->assertSame(1, $this->countNotifications());
    }

    #[Config('admin/visus_sso/sp_key_expiry_warning_days', 30)]
    #[Config('admin/visus_sso/sp_key_expiry_email_recipients', 'ops@example.com')]
    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, ['expires_in' => 10 * 86400]),
        DataFixture(ServiceProviderKey::class),
    ]
    public function testNewerKeyThatStaysValidPreventsNotice(): void
    {
        Bootstrap::getObjectManager()->create(NotifySpKeyExpiry::class)->execute();

        $this->assertSame(0, $this->countNotifications());
    }

    /**
     * Count the admin notifications of the expiry.
     */
    private function countNotifications(): int
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from($connection->getTableName('adminnotification_inbox'), 'COUNT(*)')
            ->where('title = ?', self::TITLE);

        return (int)$connection->fetchOne($select);
    }
}

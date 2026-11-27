<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\ResourceModel\AbstractAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\AuditTriggers as DomainAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers as ProviderAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers as SpKeyAuditTriggers;

/**
 * Integration tests of the repair of the audit triggers against the triggers that MySQL reports.
 *
 * Trigger statements commit the transaction, so the tests run without database isolation and put the triggers
 * back after each test.
 */
#[DbIsolation(false)]
class AuditTriggersRepairTest extends TestCase
{
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    /**
     * @var ProviderAuditTriggers
     */
    private ProviderAuditTriggers $providerTriggers;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->connection = $objectManager->get(ResourceConnection::class)->getConnection();
        $this->providerTriggers = $objectManager->get(ProviderAuditTriggers::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->providerTriggers->create();
    }

    /**
     * @return array<string,array{class-string<AbstractAuditTriggers>}>
     */
    public static function triggersProvider(): array
    {
        return [
            'provider' => [ProviderAuditTriggers::class],
            'domain' => [DomainAuditTriggers::class],
            'SP key' => [SpKeyAuditTriggers::class],
        ];
    }

    /**
     * The installed triggers match, however MySQL lays out the trigger body that it reports.
     *
     * @param class-string<AbstractAuditTriggers> $class
     */
    #[DataProvider('triggersProvider')]
    public function testInstalledTriggersNeedNoRepair(string $class): void
    {
        $this->assertSame([], Bootstrap::getObjectManager()->get($class)->repair());
    }

    public function testRepairRecreatesAMissingTrigger(): void
    {
        $name = $this->getTriggerName('delete');
        $this->connection->dropTrigger($name);

        $this->assertSame([$name], $this->providerTriggers->repair());
        $this->assertTrue($this->hasTrigger($name));
        $this->assertSame([], $this->providerTriggers->repair());
    }

    public function testRepairRecreatesATriggerWhoseBodyWasAltered(): void
    {
        $name = $this->getTriggerName('update');
        $this->replaceTrigger($name, 'AFTER UPDATE', 'visus_admin_sso_provider');

        $this->assertSame([$name], $this->providerTriggers->repair());
        $this->assertSame([], $this->providerTriggers->repair());
    }

    public function testRepairRecreatesATriggerThatSitsOnAnotherTable(): void
    {
        $name = $this->getTriggerName('insert');
        $this->replaceTrigger($name, 'AFTER INSERT', 'visus_admin_sso_domain');

        $this->assertSame([$name], $this->providerTriggers->repair());
        $this->assertSame([], $this->providerTriggers->repair());
    }

    public function testRepairRecreatesEverythingWhenNoTriggerExists(): void
    {
        $this->providerTriggers->drop();

        $names = [$this->getTriggerName('insert'), $this->getTriggerName('update'), $this->getTriggerName('delete')];
        foreach ($names as $name) {
            $this->assertFalse($this->hasTrigger($name));
        }

        $this->assertSame($names, $this->providerTriggers->repair());
        foreach ($names as $name) {
            $this->assertTrue($this->hasTrigger($name));
        }
    }

    /**
     * Get the name of a provider audit trigger.
     *
     * @param string $event
     */
    private function getTriggerName(string $event): string
    {
        return strtolower($this->connection->getTableName('visus_admin_sso_provider') . '_audit_' . $event);
    }

    /**
     * Replace a trigger with one that logs nothing.
     *
     * @param string $name
     * @param string $timing The time and event, such as "AFTER UPDATE"
     * @param string $table
     */
    private function replaceTrigger(string $name, string $timing, string $table): void
    {
        $this->connection->dropTrigger($name);
        $this->connection->query(sprintf(
            'CREATE TRIGGER %s %s ON %s FOR EACH ROW SET @visus_admin_sso_test = 1',
            $this->connection->quoteIdentifier($name),
            $timing,
            $this->connection->quoteIdentifier($this->connection->getTableName($table))
        ));
    }

    /**
     * Check if MySQL has a trigger.
     *
     * @param string $name
     */
    private function hasTrigger(string $name): bool
    {
        $select = $this->connection->select()
            ->from('information_schema.TRIGGERS', 'COUNT(*)')
            ->where('TRIGGER_SCHEMA = DATABASE()')
            ->where('TRIGGER_NAME = ?', $name);

        return (int)$this->connection->fetchOne($select) === 1;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\LogRetentionInterface;
use Visus\AdminSsoLogin\Api\ProviderLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyLogRepositoryInterface;

/**
 * Integration tests of the deletion of old log entries, which the log cleanup cron jobs run.
 */
#[DbIsolation(true)]
class LogRetentionTest extends TestCase
{
    private const int LIFETIME_DAYS = 30;

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }

    /**
     * @return array<string,array{class-string<LogRetentionInterface>,string,string,array<string,mixed>}>
     */
    public static function logProvider(): array
    {
        $change = ['action' => 'update', 'old_value' => 'a', 'new_value' => 'b', 'db_user' => 'test@localhost'];

        return [
            'login log' => [
                LoginLogRepositoryInterface::class,
                'visus_admin_sso_login_log',
                'email',
                ['status' => 'success'],
            ],
            'provider log' => [
                ProviderLogRepositoryInterface::class,
                'visus_admin_sso_provider_log',
                'field',
                ['provider_code' => 'okta'] + $change,
            ],
            'domain log' => [
                DomainLogRepositoryInterface::class,
                'visus_admin_sso_domain_log',
                'field',
                ['domain' => 'example.org'] + $change,
            ],
            'SP key log' => [
                ServiceProviderKeyLogRepositoryInterface::class,
                'visus_admin_sso_sp_key_log',
                'field',
                ['key_number' => 1] + $change,
            ],
        ];
    }

    /**
     * @param class-string<LogRetentionInterface> $repositoryInterface
     * @param string $table
     * @param string $labelColumn A column that tells the entries of the test apart
     * @param array<string,mixed> $row The other values that the table requires
     */
    #[DataProvider('logProvider')]
    public function testDeleteOlderThanDeletesOnlyEntriesPastTheLifetime(
        string $repositoryInterface,
        string $table,
        string $labelColumn,
        array $row
    ): void {
        $hoursOfLifetime = self::LIFETIME_DAYS * 24;
        $this->insert($table, [$labelColumn => 'expired'] + $row, $hoursOfLifetime + 1);
        $this->insert($table, [$labelColumn => 'kept'] + $row, $hoursOfLifetime - 1);
        $this->insert($table, [$labelColumn => 'new'] + $row, 0);

        $deleted = Bootstrap::getObjectManager()->get($repositoryInterface)->deleteOlderThan(self::LIFETIME_DAYS);

        $this->assertSame(1, $deleted);
        $this->assertSame(['kept', 'new'], $this->connection->fetchCol(
            $this->connection->select()
                ->from($this->connection->getTableName($table), $labelColumn)
                ->where($labelColumn . ' IN (?)', ['expired', 'kept', 'new'])
                ->order($labelColumn)
        ));
    }

    /**
     * Insert a log entry with a creation time some hours ago.
     *
     * @param string $table
     * @param array<string,mixed> $row
     * @param int $hoursAgo
     */
    private function insert(string $table, array $row, int $hoursAgo): void
    {
        $this->connection->insert(
            $this->connection->getTableName($table),
            $row + ['created_at' => new Expression('UTC_TIMESTAMP() - INTERVAL ' . $hoursAgo . ' HOUR')]
        );
    }
}

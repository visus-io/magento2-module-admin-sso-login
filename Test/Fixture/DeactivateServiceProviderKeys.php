<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

/**
 * Deactivates every service provider key, so a test starts without an active key.
 */
readonly class DeactivateServiceProviderKeys implements RevertibleDataFixtureInterface
{
    private const string KEY_IDS = 'key_ids';

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function apply(array $data = []): ?DataObject
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('visus_admin_sso_sp_key');
        $keyIds = $connection->fetchCol($connection->select()->from($table, 'key_id')->where('is_active = 1'));
        if ($keyIds !== []) {
            $connection->update($table, ['is_active' => 0], ['key_id IN (?)' => $keyIds]);
        }

        return new DataObject([self::KEY_IDS => $keyIds]);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(DataObject $data): void
    {
        $keyIds = (array)$data->getData(self::KEY_IDS);
        if ($keyIds !== []) {
            $this->resourceConnection->getConnection()->update(
                $this->resourceConnection->getTableName('visus_admin_sso_sp_key'),
                ['is_active' => 1],
                ['key_id IN (?)' => $keyIds]
            );
        }
    }
}

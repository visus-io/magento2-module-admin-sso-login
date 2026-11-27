<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogInterface;

class ServiceProviderKeyLog extends AbstractDb
{
    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_sp_key_log', 'log_id');
    }

    /**
     * Delete the entries that are older than the given number of days.
     *
     * @param int $days
     * @return int The number of deleted entries
     * @throws LocalizedException
     */
    public function deleteOlderThan(int $days): int
    {
        return (int)$this->getConnection()->delete(
            $this->getMainTable(),
            [ServiceProviderKeyLogInterface::CREATED_AT . ' < UTC_TIMESTAMP() - INTERVAL ? DAY' => $days]
        );
    }
}

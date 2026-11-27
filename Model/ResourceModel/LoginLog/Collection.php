<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\LoginLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\LoginLog as LoginLogModel;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog as LoginLogResource;

/**
 * @method LoginLogModel[] getItems()
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'log_id';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(LoginLogModel::class, LoginLogResource::class);
    }
}

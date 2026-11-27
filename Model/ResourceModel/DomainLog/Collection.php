<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\DomainLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\DomainLog as DomainLogModel;
use Visus\AdminSsoLogin\Model\ResourceModel\DomainLog as DomainLogResource;

/**
 * @method DomainLogModel[] getItems()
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
        $this->_init(DomainLogModel::class, DomainLogResource::class);
    }
}

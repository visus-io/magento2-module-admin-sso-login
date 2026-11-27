<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKeyLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\ServiceProviderKeyLog as ServiceProviderKeyLogModel;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKeyLog as ServiceProviderKeyLogResource;

/**
 * @method ServiceProviderKeyLogModel[] getItems()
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
        $this->_init(ServiceProviderKeyLogModel::class, ServiceProviderKeyLogResource::class);
    }
}

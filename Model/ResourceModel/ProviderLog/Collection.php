<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ProviderLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\ProviderLog as ProviderLogModel;
use Visus\AdminSsoLogin\Model\ResourceModel\ProviderLog as ProviderLogResource;

/**
 * @method ProviderLogModel[] getItems()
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
        $this->_init(ProviderLogModel::class, ProviderLogResource::class);
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as ServiceProviderKeyResource;
use Visus\AdminSsoLogin\Model\ServiceProviderKey as ServiceProviderKeyModel;

/**
 * @method ServiceProviderKeyModel[] getItems()
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'key_id';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(ServiceProviderKeyModel::class, ServiceProviderKeyResource::class);
    }
}

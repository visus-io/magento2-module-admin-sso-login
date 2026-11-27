<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Provider;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\Provider as ProviderModel;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider as ProviderResource;

/**
 * @method ProviderModel[] getItems()
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'provider_id';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(ProviderModel::class, ProviderResource::class);
    }

    /**
     * Unserialize the settings.
     *
     * A collection load does not do this automatically.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        $resource = $this->getResource();
        /** @var ProviderModel $item */
        foreach ($this->_items as $item) {
            $resource->unserializeFields($item);
        }

        return parent::_afterLoad();
    }
}

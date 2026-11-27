<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Identity;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\Identity as IdentityModel;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;

/**
 * @method IdentityModel[] getItems()
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'identity_id';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(IdentityModel::class, IdentityResource::class);
    }

    /**
     * Unserialize the attributes.
     *
     * A collection load does not do this automatically.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        $resource = $this->getResource();
        /** @var IdentityModel $item */
        foreach ($this->_items as $item) {
            $resource->unserializeFields($item);
        }

        return parent::_afterLoad();
    }
}

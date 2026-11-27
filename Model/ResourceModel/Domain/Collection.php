<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Domain;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Visus\AdminSsoLogin\Model\Domain as DomainModel;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;

/**
 * @method DomainModel[] getItems()
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'domain_id';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(DomainModel::class, DomainResource::class);
    }
}

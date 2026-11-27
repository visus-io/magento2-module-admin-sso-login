<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

class AdminRole implements OptionSourceInterface
{
    /**
     * @var array<int,array{value:int,label:string}>|null
     */
    private ?array $options = null;

    /**
     * @param RoleCollectionFactory $roleCollectionFactory
     */
    public function __construct(
        private readonly RoleCollectionFactory $roleCollectionFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        if ($this->options === null) {
            $this->options = [];
            $collection = $this->roleCollectionFactory->create();
            $collection->addFieldToFilter('role_type', Group::ROLE_TYPE);
            $collection->setOrder('role_name', 'ASC');
            foreach ($collection->getItems() as $role) {
                $this->options[] = [
                    'value' => (int)$role->getId(),
                    'label' => (string)$role->getData('role_name'),
                ];
            }
        }

        return $this->options;
    }
}

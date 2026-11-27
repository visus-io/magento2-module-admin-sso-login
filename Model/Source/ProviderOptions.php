<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;

class ProviderOptions implements OptionSourceInterface
{
    /**
     * @var array<int,array{value:int,label:string}>|null
     */
    private ?array $options = null;

    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory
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
            $collection = $this->collectionFactory->create();
            $collection->setOrder(ProviderInterface::NAME, 'ASC');
            foreach ($collection->getItems() as $provider) {
                $this->options[] = [
                    'value' => (int)$provider->getProviderId(),
                    'label' => (string)$provider->getName(),
                ];
            }
        }

        return $this->options;
    }
}

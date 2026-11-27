<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderLogSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderLogSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\ProviderLogRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ProviderLog as ProviderLogResource;
use Visus\AdminSsoLogin\Model\ResourceModel\ProviderLog\CollectionFactory;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ProviderLogRepository implements ProviderLogRepositoryInterface
{
    /**
     * @param ProviderLogResource $resource
     * @param CollectionFactory $collectionFactory
     * @param ProviderLogSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     */
    public function __construct(
        private readonly ProviderLogResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly ProviderLogSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): ProviderLogSearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        $searchResults = $this->searchResultsFactory->create();
        $searchResults->setSearchCriteria($searchCriteria);
        $searchResults->setItems($collection->getItems());
        $searchResults->setTotalCount($collection->getSize());

        return $searchResults;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteOlderThan(int $days): int
    {
        return $this->resource->deleteOlderThan($days);
    }
}

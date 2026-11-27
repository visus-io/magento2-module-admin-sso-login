<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyLogRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKeyLog as ServiceProviderKeyLogResource;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKeyLog\CollectionFactory;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ServiceProviderKeyLogRepository implements ServiceProviderKeyLogRepositoryInterface
{
    /**
     * @param ServiceProviderKeyLogResource $resource
     * @param CollectionFactory $collectionFactory
     * @param ServiceProviderKeyLogSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     */
    public function __construct(
        private readonly ServiceProviderKeyLogResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly ServiceProviderKeyLogSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): ServiceProviderKeyLogSearchResultsInterface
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

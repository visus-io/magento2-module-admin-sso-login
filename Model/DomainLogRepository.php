<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Visus\AdminSsoLogin\Api\Data\DomainLogSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\DomainLogSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainLogRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\DomainLog as DomainLogResource;
use Visus\AdminSsoLogin\Model\ResourceModel\DomainLog\CollectionFactory;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class DomainLogRepository implements DomainLogRepositoryInterface
{
    /**
     * @param DomainLogResource $resource
     * @param CollectionFactory $collectionFactory
     * @param DomainLogSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     */
    public function __construct(
        private readonly DomainLogResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly DomainLogSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): DomainLogSearchResultsInterface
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

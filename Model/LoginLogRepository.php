<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Exception;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog as LoginLogResource;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog\CollectionFactory;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class LoginLogRepository implements LoginLogRepositoryInterface
{
    /**
     * @param LoginLogResource $resource
     * @param CollectionFactory $collectionFactory
     * @param LoginLogSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     */
    public function __construct(
        private readonly LoginLogResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly LoginLogSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(LoginLogInterface $loginLog): LoginLogInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$loginLog instanceof LoginLog) {
            throw new CouldNotSaveException(__('The SSO login log entry must be an instance of %1.', LoginLog::class));
        }

        try {
            $this->resource->save($loginLog);
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $loginLog;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): LoginLogSearchResultsInterface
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

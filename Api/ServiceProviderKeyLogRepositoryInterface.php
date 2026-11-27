<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogSearchResultsInterface;

/**
 * Database triggers write the entries, so there is no save method.
 *
 * @api
 */
interface ServiceProviderKeyLogRepositoryInterface extends LogRetentionInterface
{
    /**
     * Get the service provider key change log entries that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): ServiceProviderKeyLogSearchResultsInterface;

    /**
     * Delete the service provider key change log entries that are older than the given number of days.
     *
     * @param int $days
     * @return int The number of deleted entries
     * @throws LocalizedException
     */
    public function deleteOlderThan(int $days): int;
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderLogSearchResultsInterface;

/**
 * Database triggers write the entries, so there is no save method.
 *
 * @api
 */
interface ProviderLogRepositoryInterface extends LogRetentionInterface
{
    /**
     * Get the provider change log entries that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): ProviderLogSearchResultsInterface;

    /**
     * Delete the provider change log entries that are older than the given number of days.
     *
     * @param int $days
     * @return int The number of deleted entries
     * @throws LocalizedException
     */
    public function deleteOlderThan(int $days): int;
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogSearchResultsInterface;

/**
 * Repository of the SSO login log entries.
 *
 * @api
 */
interface LoginLogRepositoryInterface extends LogRetentionInterface
{
    /**
     * Save the login log entry.
     *
     * @param LoginLogInterface $loginLog
     * @throws CouldNotSaveException
     */
    public function save(LoginLogInterface $loginLog): LoginLogInterface;

    /**
     * Get the login log entries that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): LoginLogSearchResultsInterface;

    /**
     * Delete the login log entries that are older than the given number of days.
     *
     * @param int $days
     * @return int The number of deleted entries
     * @throws LocalizedException
     */
    public function deleteOlderThan(int $days): int;
}

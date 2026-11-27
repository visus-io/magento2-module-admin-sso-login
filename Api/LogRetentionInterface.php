<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * A log from which the module can delete old entries.
 *
 * @api
 */
interface LogRetentionInterface
{
    /**
     * Delete the log entries that are older than the given number of days.
     *
     * @param int $days
     * @return int The number of deleted entries
     * @throws LocalizedException
     */
    public function deleteOlderThan(int $days): int;
}

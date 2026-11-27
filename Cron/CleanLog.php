<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\LogRetentionInterface;
use Visus\AdminSsoLogin\Model\Config;

/**
 * Cron job that deletes the old entries of a log.
 *
 * Each log has its own virtual type in di.xml, with its repository and the configuration path of its lifetime.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CleanLog
{
    /**
     * @param Config $config
     * @param LogRetentionInterface $logRepository
     * @param string $lifetimePath The configuration path of the lifetime of the log
     */
    public function __construct(
        private readonly Config $config,
        private readonly LogRetentionInterface $logRepository,
        private readonly string $lifetimePath
    ) {
    }

    /**
     * Delete the log entries that are older than the configured lifetime.
     *
     * A lifetime of 0 keeps every entry.
     *
     * @throws LocalizedException
     */
    public function execute(): void
    {
        $days = $this->config->getLogLifetime($this->lifetimePath);
        if ($days === 0) {
            return;
        }

        $this->logRepository->deleteOlderThan($days);
    }
}

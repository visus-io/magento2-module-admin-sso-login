<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AbstractAuditTriggers;

/**
 * Cron job that repairs the triggers of a change log.
 *
 * Each change log has its own virtual type in di.xml, with its triggers and the name of what it logs.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class RepairAuditTriggers
{
    /**
     * @param AbstractAuditTriggers $auditTriggers
     * @param LoggerInterface $logger
     * @param string $entityLabel What the change log logs, such as "domain"
     */
    public function __construct(
        private readonly AbstractAuditTriggers $auditTriggers,
        private readonly LoggerInterface $logger,
        private readonly string $entityLabel
    ) {
    }

    /**
     * Create again the change log triggers that are missing or changed.
     *
     * The job logs a repair as critical. The change log does not contain the changes that occurred while a trigger
     * was missing. In normal operation, the triggers stay in the database.
     */
    public function execute(): void
    {
        $repaired = $this->auditTriggers->repair();
        if (!$repaired) {
            return;
        }

        $this->logger->critical(
            sprintf(
                'Admin SSO %s change log triggers were missing or altered and have been recreated.'
                . ' %s changes made in the meantime were not logged.',
                $this->entityLabel,
                ucfirst($this->entityLabel)
            ),
            ['triggers' => $repaired]
        );
    }
}

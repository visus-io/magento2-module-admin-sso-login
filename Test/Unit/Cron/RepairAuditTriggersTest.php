<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Cron;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Cron\RepairAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers;

class RepairAuditTriggersTest extends TestCase
{
    public function testExecuteLogsARepairAsCritical(): void
    {
        $auditTriggers = $this->createStub(AuditTriggers::class);
        $auditTriggers->method('repair')->willReturn(['visus_admin_sso_sp_key_audit_update']);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects($this->once())
            ->method('critical')
            ->with(
                'Admin SSO service provider key change log triggers were missing or altered and have been recreated.'
                . ' Service provider key changes made in the meantime were not logged.',
                ['triggers' => ['visus_admin_sso_sp_key_audit_update']]
            );

        new RepairAuditTriggers($auditTriggers, $logger, 'service provider key')->execute();
    }

    public function testExecuteStaysQuietWhenNothingNeededRepair(): void
    {
        $auditTriggers = $this->createMock(AuditTriggers::class);
        $auditTriggers->expects($this->once())->method('repair')->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects($this->never())->method('critical');

        new RepairAuditTriggers($auditTriggers, $logger, 'domain')->execute();
    }
}

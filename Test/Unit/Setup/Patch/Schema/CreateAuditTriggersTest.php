<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Setup\Patch\Schema;

use Magento\Framework\Setup\SchemaSetupInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\AuditTriggers as DomainAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers as ProviderAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers as SpKeyAuditTriggers;
use Visus\AdminSsoLogin\Setup\Patch\Schema\CreateDomainAuditTriggers;
use Visus\AdminSsoLogin\Setup\Patch\Schema\CreateProviderAuditTriggers;
use Visus\AdminSsoLogin\Setup\Patch\Schema\CreateSpKeyAuditTriggers;

/**
 * Unit tests of the schema patches that create the audit triggers.
 */
class CreateAuditTriggersTest extends TestCase
{
    /**
     * @return array<string,array{class-string,class-string}>
     */
    public static function patchProvider(): array
    {
        return [
            'provider' => [CreateProviderAuditTriggers::class, ProviderAuditTriggers::class],
            'domain' => [CreateDomainAuditTriggers::class, DomainAuditTriggers::class],
            'SP key' => [CreateSpKeyAuditTriggers::class, SpKeyAuditTriggers::class],
        ];
    }

    /**
     * @param class-string $patchClass
     * @param class-string $auditTriggersClass
     */
    #[DataProvider('patchProvider')]
    public function testApplyCreatesTheTriggers(string $patchClass, string $auditTriggersClass): void
    {
        $auditTriggers = $this->createMock($auditTriggersClass);
        $patch = new $patchClass($this->createStub(SchemaSetupInterface::class), $auditTriggers);

        $auditTriggers->expects($this->once())->method('create');
        $auditTriggers->expects($this->never())->method('drop');

        $this->assertSame($patch, $patch->apply());
    }

    /**
     * @param class-string $patchClass
     * @param class-string $auditTriggersClass
     */
    #[DataProvider('patchProvider')]
    public function testRevertDropsTheTriggers(string $patchClass, string $auditTriggersClass): void
    {
        $auditTriggers = $this->createMock($auditTriggersClass);
        $patch = new $patchClass($this->createStub(SchemaSetupInterface::class), $auditTriggers);

        $auditTriggers->expects($this->once())->method('drop');
        $auditTriggers->expects($this->never())->method('create');

        $patch->revert();
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Setup\Patch\Schema;

use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers;

/**
 * Create the triggers that write the provider change log.
 *
 * Declarative schema does not support triggers, so this patch creates them. A patch runs only one time.
 * The visus_admin_sso_repair_provider_audit_triggers cron job creates the triggers again if they go missing
 * later.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CreateProviderAuditTriggers implements SchemaPatchInterface, PatchRevertableInterface
{
    /**
     * @param SchemaSetupInterface $schemaSetup
     * @param AuditTriggers $auditTriggers
     */
    public function __construct(
        private readonly SchemaSetupInterface $schemaSetup,
        private readonly AuditTriggers $auditTriggers
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function apply(): static
    {
        $this->schemaSetup->startSetup();
        $this->auditTriggers->create();
        $this->schemaSetup->endSetup();

        return $this;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(): void
    {
        $this->schemaSetup->startSetup();
        $this->auditTriggers->drop();
        $this->schemaSetup->endSetup();
    }
}

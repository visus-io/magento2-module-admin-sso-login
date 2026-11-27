<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Domain;

use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AbstractAuditTriggers;

/**
 * The database triggers that write the domain change log.
 *
 * The log does not include the ID of a deleted domain, because the domain row is gone. The foreign key to the
 * provider table does not cascade, because MySQL does not fire triggers for a cascaded delete.
 */
class AuditTriggers extends AbstractAuditTriggers
{
    /**
     * Columns that decide which admin users must log in through which provider.
     *
     * The verification key is not logged. The log shows when the domain gains or loses its verification.
     */
    public const array AUDITED_COLUMNS = [
        DomainInterface::DOMAIN,
        DomainInterface::PROVIDER_ID,
        DomainInterface::IS_VERIFIED,
    ];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getSourceTable(): string
    {
        return 'visus_admin_sso_domain';
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLogTable(): string
    {
        return 'visus_admin_sso_domain_log';
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getAuditedColumns(): array
    {
        return self::AUDITED_COLUMNS;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getIdColumns(): array
    {
        return ['domain_id', DomainInterface::DOMAIN_ID];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLabelColumns(): array
    {
        return ['domain', DomainInterface::DOMAIN];
    }
}

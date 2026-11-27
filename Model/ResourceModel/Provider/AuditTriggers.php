<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Provider;

use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AbstractAuditTriggers;

/**
 * The database triggers that write the provider change log.
 *
 * The log does not include the ID of a deleted provider, because the provider row is gone.
 */
class AuditTriggers extends AbstractAuditTriggers
{
    /**
     * Columns that control who can log in, and with which identity.
     *
     * The NameID format decides which identifier links an IdP user to an admin user. The settings hold the
     * attribute mapping and the signature requirements.
     */
    public const array AUDITED_COLUMNS = [
        ProviderInterface::IS_ACTIVE,
        ProviderInterface::IDP_ENTITY_ID,
        ProviderInterface::IDP_SSO_URL,
        ProviderInterface::IDP_X509_CERT,
        ProviderInterface::NAME_ID_FORMAT,
        ProviderInterface::AUTO_PROVISION,
        ProviderInterface::DEFAULT_ROLE_ID,
        ProviderInterface::SETTINGS,
    ];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getSourceTable(): string
    {
        return 'visus_admin_sso_provider';
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLogTable(): string
    {
        return 'visus_admin_sso_provider_log';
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
        return ['provider_id', ProviderInterface::PROVIDER_ID];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLabelColumns(): array
    {
        return ['provider_code', ProviderInterface::CODE];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey;

use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AbstractAuditTriggers;

/**
 * The database triggers that write the service provider key change log.
 *
 * The log does not include the ID of a deleted key in its key_id column, because the key row is gone. The
 * key_number column keeps the ID instead.
 *
 * The log never contains the private key, not even encrypted. It keeps the SHA-256 digest of the encrypted value, so a
 * change of the key is visible.
 */
class AuditTriggers extends AbstractAuditTriggers
{
    /**
     * Columns that decide which keys sign the requests and decrypt the assertions.
     *
     * The expiry decides if a key can sign, so the log also records a change of the expiry outside the certificate.
     */
    public const array AUDITED_COLUMNS = [
        ServiceProviderKeyInterface::IS_ACTIVE,
        ServiceProviderKeyInterface::X509_CERT,
        ServiceProviderKeyInterface::EXPIRES_AT,
        ServiceProviderKeyInterface::PRIVATE_KEY,
    ];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getSourceTable(): string
    {
        return 'visus_admin_sso_sp_key';
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLogTable(): string
    {
        return 'visus_admin_sso_sp_key_log';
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
        return ['key_id', ServiceProviderKeyInterface::KEY_ID];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function getLabelColumns(): array
    {
        return ['key_number', ServiceProviderKeyInterface::KEY_ID];
    }

    /**
     * Keep the digest of the encrypted private key, and the value of the other columns.
     *
     * @param string $column
     * @param string $field
     * @param string $row
     */
    #[\Override]
    protected function getLoggedValue(string $column, string $field, string $row): string
    {
        return $field === ServiceProviderKeyInterface::PRIVATE_KEY
            ? "SHA2($row.$column, 256)"
            : parent::getLoggedValue($column, $field, $row);
    }
}

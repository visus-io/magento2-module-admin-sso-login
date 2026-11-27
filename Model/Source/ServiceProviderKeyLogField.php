<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers;

/**
 * Service provider key columns that the change log contains.
 */
readonly class ServiceProviderKeyLogField implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $labels = [
            ServiceProviderKeyInterface::IS_ACTIVE => __('Active'),
            ServiceProviderKeyInterface::X509_CERT => __('Certificate'),
            ServiceProviderKeyInterface::EXPIRES_AT => __('Certificate Expiry'),
            ServiceProviderKeyInterface::PRIVATE_KEY => __('Private Key'),
        ];

        $options = [];
        foreach (AuditTriggers::AUDITED_COLUMNS as $column) {
            $options[] = ['value' => $column, 'label' => $labels[$column] ?? $column];
        }

        return $options;
    }
}

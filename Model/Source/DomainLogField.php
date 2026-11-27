<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\AuditTriggers;

/**
 * Domain columns that the change log contains.
 */
readonly class DomainLogField implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $labels = [
            DomainInterface::DOMAIN => __('Domain'),
            DomainInterface::PROVIDER_ID => __('Provider'),
            DomainInterface::IS_VERIFIED => __('Verified'),
        ];

        $options = [];
        foreach (AuditTriggers::AUDITED_COLUMNS as $column) {
            $options[] = ['value' => $column, 'label' => $labels[$column] ?? $column];
        }

        return $options;
    }
}

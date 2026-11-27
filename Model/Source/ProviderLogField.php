<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers;

/**
 * Provider columns that the change log contains.
 */
readonly class ProviderLogField implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $labels = [
            ProviderInterface::IS_ACTIVE => __('Active'),
            ProviderInterface::IDP_ENTITY_ID => __('IdP Entity ID'),
            ProviderInterface::IDP_SSO_URL => __('IdP Single Sign-On URL'),
            ProviderInterface::IDP_X509_CERT => __('IdP Signing Certificates'),
            ProviderInterface::NAME_ID_FORMAT => __('NameID Format'),
            ProviderInterface::AUTO_PROVISION => __('Create Admin User On First Login'),
            ProviderInterface::DEFAULT_ROLE_ID => __('Role For Provisioned Users'),
            ProviderInterface::SETTINGS => __('Attribute Mapping And Signing Options'),
        ];

        $options = [];
        foreach (AuditTriggers::AUDITED_COLUMNS as $column) {
            $options[] = ['value' => $column, 'label' => $labels[$column] ?? $column];
        }

        return $options;
    }
}

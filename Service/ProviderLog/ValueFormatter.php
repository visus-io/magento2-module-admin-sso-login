<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ProviderLog;

use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Service\CertificateFormatter;

/**
 * Makes the old and new values of a provider change log entry readable.
 */
class ValueFormatter
{
    /**
     * @var array<int,string>|null The role names, with the role ID as the key
     */
    private ?array $roleNames = null;

    /**
     * @param RoleCollectionFactory $roleCollectionFactory
     * @param CertificateFormatter $certificateFormatter
     */
    public function __construct(
        private readonly RoleCollectionFactory $roleCollectionFactory,
        private readonly CertificateFormatter $certificateFormatter
    ) {
    }

    /**
     * Format the value of a provider column.
     *
     * @param string $field The name of the provider column
     * @param string|null $value
     */
    public function format(string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            ProviderInterface::IDP_X509_CERT => $this->certificateFormatter->format($value),
            ProviderInterface::DEFAULT_ROLE_ID => $this->formatRole($value),
            ProviderInterface::AUTO_PROVISION,
            ProviderInterface::IS_ACTIVE => (string)($value === '1' ? __('Yes') : __('No')),
            default => $value,
        };
    }

    /**
     * Add the role name to a role ID.
     *
     * @param string $value The role ID
     */
    private function formatRole(string $value): string
    {
        $name = $this->getRoleNames()[(int)$value] ?? null;

        return $name === null ? (string)__('ID %1', $value) : (string)__('%1 (ID %2)', $name, $value);
    }

    /**
     * Get the names of the user roles.
     *
     * @return array<int,string> The role names, with the role ID as the key
     */
    private function getRoleNames(): array
    {
        if ($this->roleNames === null) {
            $this->roleNames = [];
            $collection = $this->roleCollectionFactory->create();
            $collection->addFieldToFilter('role_type', Group::ROLE_TYPE);
            foreach ($collection->getItems() as $role) {
                $this->roleNames[(int)$role->getId()] = (string)$role->getData('role_name');
            }
        }

        return $this->roleNames;
    }
}

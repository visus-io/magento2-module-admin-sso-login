<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\DomainLog;

use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Model\Source\ProviderOptions;

/**
 * Makes the old and new values of a domain change log entry readable.
 */
class ValueFormatter
{
    /**
     * @var array<int,string>|null The provider names, with the provider ID as the key
     */
    private ?array $providerNames = null;

    /**
     * @param ProviderOptions $providerOptions
     */
    public function __construct(
        private readonly ProviderOptions $providerOptions
    ) {
    }

    /**
     * Format the value of a domain column.
     *
     * @param string $field The name of the domain column
     * @param string|null $value
     */
    public function format(string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            DomainInterface::PROVIDER_ID => $this->formatProvider($value),
            DomainInterface::IS_VERIFIED => (string)($value === '1' ? __('Yes') : __('No')),
            default => $value,
        };
    }

    /**
     * Add the provider name to a provider ID.
     *
     * @param string $value The provider ID
     */
    private function formatProvider(string $value): string
    {
        $name = $this->getProviderNames()[(int)$value] ?? null;

        return $name === null ? (string)__('ID %1', $value) : (string)__('%1 (ID %2)', $name, $value);
    }

    /**
     * Get the names of the providers.
     *
     * @return array<int,string> The provider names, with the provider ID as the key
     */
    private function getProviderNames(): array
    {
        if ($this->providerNames === null) {
            $options = $this->providerOptions->toOptionArray();
            $this->providerNames = array_column($options, 'label', 'value');
        }

        return $this->providerNames;
    }
}

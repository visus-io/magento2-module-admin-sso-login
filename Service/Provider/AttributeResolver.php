<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;

/**
 * Applies the mapping, the custom attributes, and the role mapping of a provider to an assertion.
 *
 * The assertion consumer service calls it after it checks the assertion. A mapped attribute matches the name or the
 * friendly name of an assertion attribute exactly, and a role rule matches a group value exactly.
 */
readonly class AttributeResolver
{
    /**
     * @param Settings $settings
     */
    public function __construct(
        private Settings $settings
    ) {
    }

    /**
     * Resolve the attributes of an assertion.
     *
     * @param ProviderInterface $provider
     * @param Attribute[] $attributes The attributes of the attribute statements, decrypted
     */
    public function resolve(ProviderInterface $provider, array $attributes): ResolvedAttributes
    {
        $settings = $this->settings->normalize($provider->getSettings());

        $userFields = [];
        foreach ($settings[Settings::ATTRIBUTE_MAPPING] as $field => $name) {
            $value = $name === null ? null : ($this->getValues($attributes, $name)[0] ?? null);
            if ($value !== null) {
                $userFields[$field] = $value;
            }
        }

        $customAttributes = [];
        foreach ($settings[Settings::CUSTOM_ATTRIBUTES] as $row) {
            $values = $this->getValues($attributes, $row[Settings::ATTRIBUTE]);
            if ($values) {
                $customAttributes[$row[Settings::CODE]] = $values;
            }
        }

        $roleMapping = $settings[Settings::ROLE_MAPPING];
        $roleId = $this->matchRole($attributes, $roleMapping);

        return new ResolvedAttributes(
            $userFields,
            $customAttributes,
            $roleId ?? $provider->getDefaultRoleId(),
            $roleId !== null,
            $roleId === null && $roleMapping[Settings::DENY_UNMATCHED],
            $roleMapping[Settings::SYNC_ON_LOGIN]
        );
    }

    /**
     * Get the role of the first rule that matches a value of the group attribute.
     *
     * @param Attribute[] $attributes
     * @param array<string,mixed> $roleMapping The normalized role mapping
     * @return int|null Null when no rule matches
     */
    private function matchRole(array $attributes, array $roleMapping): ?int
    {
        if ($roleMapping[Settings::ATTRIBUTE] === null) {
            return null;
        }

        $groups = $this->getValues($attributes, $roleMapping[Settings::ATTRIBUTE]);
        $rule = array_find(
            $roleMapping[Settings::RULES],
            fn (array $rule): bool => in_array($rule[Settings::VALUE], $groups, true)
        );

        return $rule[Settings::ROLE_ID] ?? null;
    }

    /**
     * Get the values that are not empty of the attributes with a name or a friendly name.
     *
     * @param Attribute[] $attributes
     * @param string $name
     * @return string[]
     */
    private function getValues(array $attributes, string $name): array
    {
        $values = [];
        foreach ($attributes as $attribute) {
            if ($attribute->name === $name || $attribute->friendlyName === $name) {
                array_push($values, ...$attribute->values);
            }
        }

        return array_values(array_unique(array_filter(
            array_map('trim', $values),
            static fn (string $value): bool => $value !== ''
        )));
    }
}

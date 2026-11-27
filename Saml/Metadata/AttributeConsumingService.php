<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

/**
 * Service of a SAML service provider that uses attributes.
 */
readonly class AttributeConsumingService
{
    /**
     * @param int $index
     * @param LocalizedString[] $serviceNames
     * @param RequestedAttribute[] $requestedAttributes
     * @param LocalizedString[] $serviceDescriptions
     * @param bool|null $isDefault
     */
    public function __construct(
        public int $index,
        public array $serviceNames,
        public array $requestedAttributes,
        public array $serviceDescriptions = [],
        public ?bool $isDefault = null
    ) {
    }
}

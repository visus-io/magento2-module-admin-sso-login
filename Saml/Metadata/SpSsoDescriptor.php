<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use DateTimeImmutable;

/**
 * Service provider role of a SAML entity.
 */
readonly class SpSsoDescriptor
{
    /**
     * @param string[] $protocolSupportEnumeration The protocol namespace URIs that the role supports
     * @param IndexedEndpoint[] $assertionConsumerServices
     * @param KeyDescriptor[] $keyDescriptors
     * @param Endpoint[] $singleLogoutServices
     * @param string[] $nameIdFormats The NameID format URIs that the role supports
     * @param AttributeConsumingService[] $attributeConsumingServices
     * @param bool|null $authnRequestsSigned
     * @param bool|null $wantAssertionsSigned
     * @param string|null $errorUrl
     * @param string|null $id
     * @param DateTimeImmutable|null $validUntil
     * @param string|null $cacheDuration The maximum cache time as an ISO 8601 duration
     */
    public function __construct(
        public array $protocolSupportEnumeration,
        public array $assertionConsumerServices,
        public array $keyDescriptors = [],
        public array $singleLogoutServices = [],
        public array $nameIdFormats = [],
        public array $attributeConsumingServices = [],
        public ?bool $authnRequestsSigned = null,
        public ?bool $wantAssertionsSigned = null,
        public ?string $errorUrl = null,
        public ?string $id = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?string $cacheDuration = null
    ) {
    }
}

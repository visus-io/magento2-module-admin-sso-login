<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use DateTimeImmutable;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;

/**
 * Identity provider role of a SAML entity.
 */
readonly class IdpSsoDescriptor
{
    /**
     * @param string[] $protocolSupportEnumeration The protocol namespace URIs that the role supports
     * @param Endpoint[] $singleSignOnServices
     * @param KeyDescriptor[] $keyDescriptors
     * @param Endpoint[] $singleLogoutServices
     * @param string[] $nameIdFormats The NameID format URIs that the role supports
     * @param Attribute[] $attributes The attributes that the IdP can supply
     * @param bool|null $wantAuthnRequestsSigned
     * @param string|null $errorUrl
     * @param string|null $id
     * @param DateTimeImmutable|null $validUntil
     * @param string|null $cacheDuration The maximum cache time as an ISO 8601 duration
     */
    public function __construct(
        public array $protocolSupportEnumeration,
        public array $singleSignOnServices,
        public array $keyDescriptors = [],
        public array $singleLogoutServices = [],
        public array $nameIdFormats = [],
        public array $attributes = [],
        public ?bool $wantAuthnRequestsSigned = null,
        public ?string $errorUrl = null,
        public ?string $id = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?string $cacheDuration = null
    ) {
    }
}

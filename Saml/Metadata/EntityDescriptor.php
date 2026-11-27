<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use DateTimeImmutable;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Signature\Signature;

/**
 * Metadata of one SAML entity.
 */
readonly class EntityDescriptor
{
    /**
     * @param string $entityId
     * @param IdpSsoDescriptor[] $idpSsoDescriptors
     * @param SpSsoDescriptor[] $spSsoDescriptors
     * @param Organization|null $organization
     * @param ContactPerson[] $contactPersons
     * @param string|null $id
     * @param DateTimeImmutable|null $validUntil
     * @param string|null $cacheDuration The maximum cache time as an ISO 8601 duration
     * @param Signature|null $signature
     * @param Attribute[] $offeredClaims The claims that the WS-Federation roles of the entity offer, such as the
     *     claims of Microsoft Entra ID and AD FS
     */
    public function __construct(
        public string $entityId,
        public array $idpSsoDescriptors = [],
        public array $spSsoDescriptors = [],
        public ?Organization $organization = null,
        public array $contactPersons = [],
        public ?string $id = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?string $cacheDuration = null,
        public ?Signature $signature = null,
        public array $offeredClaims = []
    ) {
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

readonly class ContactPerson
{
    /**
     * @param ContactType $contactType
     * @param string|null $company
     * @param string|null $givenName
     * @param string|null $surName
     * @param string[] $emailAddresses
     * @param string[] $telephoneNumbers
     */
    public function __construct(
        public ContactType $contactType,
        public ?string $company = null,
        public ?string $givenName = null,
        public ?string $surName = null,
        public array $emailAddresses = [],
        public array $telephoneNumbers = []
    ) {
    }
}

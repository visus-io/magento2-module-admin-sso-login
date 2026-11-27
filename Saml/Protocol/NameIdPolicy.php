<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

readonly class NameIdPolicy
{
    /**
     * @param string|null $format The NameID format URI
     * @param string|null $spNameQualifier
     * @param bool|null $allowCreate
     */
    public function __construct(
        public ?string $format = null,
        public ?string $spNameQualifier = null,
        public ?bool $allowCreate = null
    ) {
    }
}

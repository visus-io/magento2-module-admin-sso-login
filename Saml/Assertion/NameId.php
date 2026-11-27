<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

/**
 * The model represents a NameID or an Issuer.
 */
readonly class NameId
{
    /**
     * @param string $value
     * @param string|null $format The NameID format URI
     * @param string|null $nameQualifier
     * @param string|null $spNameQualifier
     * @param string|null $spProvidedId
     */
    public function __construct(
        public string $value,
        public ?string $format = null,
        public ?string $nameQualifier = null,
        public ?string $spNameQualifier = null,
        public ?string $spProvidedId = null
    ) {
    }
}

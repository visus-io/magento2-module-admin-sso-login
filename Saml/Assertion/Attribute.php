<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

readonly class Attribute
{
    /**
     * @param string $name
     * @param string|null $nameFormat The attribute name format URI
     * @param string|null $friendlyName
     * @param string[] $values
     */
    public function __construct(
        public string $name,
        public ?string $nameFormat = null,
        public ?string $friendlyName = null,
        public array $values = []
    ) {
    }
}

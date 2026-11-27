<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

readonly class RequestedAttribute
{
    /**
     * @param string $name
     * @param string|null $nameFormat The attribute name format URI
     * @param string|null $friendlyName
     * @param string[] $values
     * @param bool|null $isRequired
     */
    public function __construct(
        public string $name,
        public ?string $nameFormat = null,
        public ?string $friendlyName = null,
        public array $values = [],
        public ?bool $isRequired = null
    ) {
    }
}

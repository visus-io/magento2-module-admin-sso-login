<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

readonly class IndexedEndpoint
{
    /**
     * @param string $binding The binding URI
     * @param string $location
     * @param int $index
     * @param bool|null $isDefault
     * @param string|null $responseLocation
     */
    public function __construct(
        public string $binding,
        public string $location,
        public int $index,
        public ?bool $isDefault = null,
        public ?string $responseLocation = null
    ) {
    }
}

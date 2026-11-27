<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

readonly class Endpoint
{
    /**
     * @param string $binding The binding URI
     * @param string $location
     * @param string|null $responseLocation
     */
    public function __construct(
        public string $binding,
        public string $location,
        public ?string $responseLocation = null
    ) {
    }
}

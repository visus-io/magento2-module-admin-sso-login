<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

readonly class StatusCode
{
    /**
     * @param string $value The status code URI
     * @param StatusCode|null $subCode The second-level status code
     */
    public function __construct(
        public string $value,
        public ?StatusCode $subCode = null
    ) {
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

readonly class Status
{
    /**
     * @param StatusCode $statusCode
     * @param string|null $message
     */
    public function __construct(
        public StatusCode $statusCode,
        public ?string $message = null
    ) {
    }
}

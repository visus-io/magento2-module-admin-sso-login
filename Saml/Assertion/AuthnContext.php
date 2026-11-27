<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

readonly class AuthnContext
{
    /**
     * @param string|null $classRef The authentication context class URI
     * @param string|null $declRef The authentication context declaration URI
     * @param string[] $authenticatingAuthorities The entity IDs of the authorities
     */
    public function __construct(
        public ?string $classRef = null,
        public ?string $declRef = null,
        public array $authenticatingAuthorities = []
    ) {
    }
}

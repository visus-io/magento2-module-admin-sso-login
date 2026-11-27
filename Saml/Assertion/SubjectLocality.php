<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

/**
 * Network location from which the user authenticated.
 */
readonly class SubjectLocality
{
    /**
     * @param string|null $address
     * @param string|null $dnsName
     */
    public function __construct(
        public ?string $address = null,
        public ?string $dnsName = null
    ) {
    }
}

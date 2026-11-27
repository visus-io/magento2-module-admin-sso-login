<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

readonly class ProxyRestriction
{
    /**
     * @param int|null $count The maximum number of indirections
     * @param string[] $audiences The entity IDs of the audiences
     */
    public function __construct(
        public ?int $count = null,
        public array $audiences = []
    ) {
    }
}

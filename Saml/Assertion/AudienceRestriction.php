<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

readonly class AudienceRestriction
{
    /**
     * @param string[] $audiences The entity IDs of the audiences
     */
    public function __construct(
        public array $audiences
    ) {
    }
}

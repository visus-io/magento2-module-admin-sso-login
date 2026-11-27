<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use DateTimeImmutable;

readonly class Conditions
{
    /**
     * @param DateTimeImmutable|null $notBefore
     * @param DateTimeImmutable|null $notOnOrAfter
     * @param AudienceRestriction[] $audienceRestrictions
     * @param bool $oneTimeUse
     * @param ProxyRestriction|null $proxyRestriction
     */
    public function __construct(
        public ?DateTimeImmutable $notBefore = null,
        public ?DateTimeImmutable $notOnOrAfter = null,
        public array $audienceRestrictions = [],
        public bool $oneTimeUse = false,
        public ?ProxyRestriction $proxyRestriction = null
    ) {
    }
}

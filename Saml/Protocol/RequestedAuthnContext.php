<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

/**
 * The context holds class references or declaration references, not the two together.
 */
readonly class RequestedAuthnContext
{
    /**
     * @param string[] $classRefs The authentication context class URIs
     * @param string[] $declRefs The authentication context declaration URIs
     * @param AuthnContextComparison|null $comparison
     */
    public function __construct(
        public array $classRefs = [],
        public array $declRefs = [],
        public ?AuthnContextComparison $comparison = null
    ) {
    }
}

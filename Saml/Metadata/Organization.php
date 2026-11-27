<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

/**
 * Organization that operates a SAML entity.
 */
readonly class Organization
{
    /**
     * @param LocalizedString[] $names
     * @param LocalizedString[] $displayNames
     * @param LocalizedString[] $urls
     */
    public function __construct(
        public array $names,
        public array $displayNames,
        public array $urls
    ) {
    }
}

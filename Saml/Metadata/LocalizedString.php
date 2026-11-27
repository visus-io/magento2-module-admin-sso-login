<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

/**
 * Text or URI of SAML metadata in one language.
 */
readonly class LocalizedString
{
    /**
     * @param string $value
     * @param string $lang The language tag
     */
    public function __construct(
        public string $value,
        public string $lang
    ) {
    }
}

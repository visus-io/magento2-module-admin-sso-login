<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

/**
 * Reference of an XML signature to the signed element.
 */
readonly class Reference
{
    /**
     * @param string $uri The reference to the ID of the signed element, with the leading number sign
     * @param string $digestMethod The digest algorithm URI
     * @param string $digestValue The base64-encoded digest
     * @param string[] $transforms The transform algorithm URIs, in document order
     */
    public function __construct(
        public string $uri,
        public string $digestMethod,
        public string $digestValue,
        public array $transforms = []
    ) {
    }
}

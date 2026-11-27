<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

/**
 * Key information of an XML signature or of an encrypted element.
 */
readonly class KeyInfo
{
    /**
     * @param string[] $x509Certificates The certificates in base64-encoded DER format
     * @param string|null $keyName
     */
    public function __construct(
        public array $x509Certificates = [],
        public ?string $keyName = null
    ) {
    }
}

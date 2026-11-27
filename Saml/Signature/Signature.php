<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

readonly class Signature
{
    /**
     * @param string $signatureMethod The signature algorithm URI
     * @param string $canonicalizationMethod The canonicalization algorithm URI
     * @param Reference[] $references
     * @param string $signatureValue The base64-encoded signature
     * @param KeyInfo|null $keyInfo
     */
    public function __construct(
        public string $signatureMethod,
        public string $canonicalizationMethod,
        public array $references,
        public string $signatureValue,
        public ?KeyInfo $keyInfo = null
    ) {
    }
}

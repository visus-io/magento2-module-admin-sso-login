<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use Visus\AdminSsoLogin\Saml\Signature\KeyInfo;

readonly class KeyDescriptor
{
    /**
     * @param KeyInfo $keyInfo
     * @param KeyUse|null $use Null if the entity uses the key to sign and to encrypt
     * @param string[] $encryptionMethods The encryption algorithm URIs that the entity supports
     */
    public function __construct(
        public KeyInfo $keyInfo,
        public ?KeyUse $use = null,
        public array $encryptionMethods = []
    ) {
    }
}

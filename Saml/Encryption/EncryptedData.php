<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

readonly class EncryptedData
{
    /**
     * @param string $algorithm The block encryption algorithm URI
     * @param string $cipherValue The base64-encoded encrypted content
     * @param EncryptedKey[] $encryptedKeys The encrypted keys inside the key information of the element
     * @param string|null $id
     * @param string|null $type The type URI of the encrypted content
     */
    public function __construct(
        public string $algorithm,
        public string $cipherValue,
        public array $encryptedKeys = [],
        public ?string $id = null,
        public ?string $type = null
    ) {
    }
}

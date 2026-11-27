<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

use Visus\AdminSsoLogin\Saml\Signature\KeyInfo;

/**
 * Encrypted key that decrypts an encrypted SAML element.
 */
readonly class EncryptedKey
{
    /**
     * @param string $algorithm The key transport algorithm URI
     * @param string $cipherValue The base64-encoded encrypted key
     * @param string|null $digestMethod The digest algorithm URI of the OAEP padding
     * @param string|null $mgfAlgorithm The mask generation function URI of the OAEP padding
     * @param string|null $recipient
     * @param string|null $id
     * @param KeyInfo|null $keyInfo The key that encrypted this key
     */
    public function __construct(
        public string $algorithm,
        public string $cipherValue,
        public ?string $digestMethod = null,
        public ?string $mgfAlgorithm = null,
        public ?string $recipient = null,
        public ?string $id = null,
        public ?KeyInfo $keyInfo = null
    ) {
    }
}

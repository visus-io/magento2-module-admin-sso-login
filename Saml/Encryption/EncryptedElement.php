<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

/**
 * The model represents an EncryptedAssertion, an EncryptedID or an EncryptedAttribute.
 */
readonly class EncryptedElement
{
    /**
     * @param EncryptedData $encryptedData
     * @param EncryptedKey[] $encryptedKeys The encrypted keys that are siblings of the encrypted data
     */
    public function __construct(
        public EncryptedData $encryptedData,
        public array $encryptedKeys = []
    ) {
    }
}

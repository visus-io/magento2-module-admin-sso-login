<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

/**
 * The algorithms that encrypt the content of an encrypted SAML element.
 *
 * GCM authenticates the content, so a changed ciphertext never decrypts. CBC does not. The IdPs that the module
 * supports still use it often, such as AD FS and Microsoft Entra ID.
 */
enum BlockEncryptionAlgorithm: string
{
    case Aes128Gcm = 'http://www.w3.org/2009/xmlenc11#aes128-gcm';
    case Aes192Gcm = 'http://www.w3.org/2009/xmlenc11#aes192-gcm';
    case Aes256Gcm = 'http://www.w3.org/2009/xmlenc11#aes256-gcm';
    case Aes128Cbc = 'http://www.w3.org/2001/04/xmlenc#aes128-cbc';
    case Aes192Cbc = 'http://www.w3.org/2001/04/xmlenc#aes192-cbc';
    case Aes256Cbc = 'http://www.w3.org/2001/04/xmlenc#aes256-cbc';

    /**
     * Get the name of the cipher for openssl_decrypt().
     */
    public function getOpensslCipher(): string
    {
        return match ($this) {
            self::Aes128Gcm => 'aes-128-gcm',
            self::Aes192Gcm => 'aes-192-gcm',
            self::Aes256Gcm => 'aes-256-gcm',
            self::Aes128Cbc => 'aes-128-cbc',
            self::Aes192Cbc => 'aes-192-cbc',
            self::Aes256Cbc => 'aes-256-cbc',
        };
    }

    /**
     * Get the length of the key, in bytes.
     */
    public function getKeyLength(): int
    {
        return match ($this) {
            self::Aes128Gcm, self::Aes128Cbc => 16,
            self::Aes192Gcm, self::Aes192Cbc => 24,
            self::Aes256Gcm, self::Aes256Cbc => 32,
        };
    }

    /**
     * Tell if the algorithm is AES-GCM, which authenticates the content.
     */
    public function isGcm(): bool
    {
        return match ($this) {
            self::Aes128Gcm, self::Aes192Gcm, self::Aes256Gcm => true,
            self::Aes128Cbc, self::Aes192Cbc, self::Aes256Cbc => false,
        };
    }
}

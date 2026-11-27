<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

enum SignatureAlgorithm: string
{
    case RsaSha256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    case RsaSha384 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha384';
    case RsaSha512 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512';
    case RsaSha1 = 'http://www.w3.org/2000/09/xmldsig#rsa-sha1';

    /**
     * Get the OpenSSL constant of the hash that the algorithm uses.
     */
    public function getOpensslAlgorithm(): int
    {
        return match ($this) {
            self::RsaSha256 => OPENSSL_ALGO_SHA256,
            self::RsaSha384 => OPENSSL_ALGO_SHA384,
            self::RsaSha512 => OPENSSL_ALGO_SHA512,
            self::RsaSha1 => OPENSSL_ALGO_SHA1,
        };
    }
}

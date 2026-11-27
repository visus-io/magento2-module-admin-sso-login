<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

enum DigestAlgorithm: string
{
    case Sha256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    case Sha384 = 'http://www.w3.org/2001/04/xmldsig-more#sha384';
    case Sha512 = 'http://www.w3.org/2001/04/xmlenc#sha512';
    case Sha1 = 'http://www.w3.org/2000/09/xmldsig#sha1';

    /**
     * Get the name of the algorithm for hash().
     */
    public function getHashAlgorithm(): string
    {
        return match ($this) {
            self::Sha256 => 'sha256',
            self::Sha384 => 'sha384',
            self::Sha512 => 'sha512',
            self::Sha1 => 'sha1',
        };
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

/**
 * The algorithms that encrypt the key of an encrypted SAML element for the service provider.
 */
enum KeyTransportAlgorithm: string
{
    case RsaOaepMgf1p = 'http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p';
    case RsaOaep = 'http://www.w3.org/2009/xmlenc11#rsa-oaep';
    case Rsa15 = 'http://www.w3.org/2001/04/xmlenc#rsa-1_5';

    /**
     * Tell if the module decrypts keys with the algorithm.
     *
     * RSA PKCS #1 v1.5 allows a padding oracle attack (Bleichenbacher), so the module refuses it.
     */
    public function isSupported(): bool
    {
        return $this !== self::Rsa15;
    }
}

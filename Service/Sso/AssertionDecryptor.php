<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DOMElement;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Encryption\DecryptionException;
use Visus\AdminSsoLogin\Saml\Encryption\Decryptor;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseException;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseParser;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Decrypts the EncryptedAssertion of a response with the active service provider keys, and reads the assertion.
 *
 * Each active key can decrypt, also a key whose certificate has expired. During a key rollover, an IdP can still
 * encrypt for the old certificate. The caller validates the decrypted assertion as an unencrypted one, with its
 * signature.
 */
readonly class AssertionDecryptor
{
    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param Decryptor $decryptor
     * @param ResponseParser $responseParser
     */
    public function __construct(
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private Decryptor $decryptor,
        private ResponseParser $responseParser
    ) {
    }

    /**
     * Decrypt an EncryptedAssertion element.
     *
     * @param DOMElement $encryptedAssertion
     * @throws LoginException When no active key decrypts the assertion, or the result is not a valid assertion
     */
    public function decrypt(DOMElement $encryptedAssertion): DecryptedAssertion
    {
        $privateKeys = [];
        foreach ($this->keyRepository->getActiveList() as $key) {
            $privateKey = $key->getPrivateKey();
            if ($privateKey !== null && $privateKey !== '') {
                $privateKeys[] = $privateKey;
            }
        }

        if ($privateKeys === []) {
            throw new LoginException(
                'The assertion is encrypted, and no service provider key is active to decrypt it.'
            );
        }

        try {
            $element = $this->decryptor->decrypt(
                $encryptedAssertion,
                $privateKeys,
                XmlNamespace::Assertion,
                'Assertion'
            );

            return new DecryptedAssertion($this->responseParser->parseAssertion($element), $element);
        } catch (DecryptionException | ResponseException $exception) {
            throw new LoginException(
                'The module cannot decrypt the assertion: ' . $exception->getMessage(),
                0,
                $exception
            );
        }
    }
}

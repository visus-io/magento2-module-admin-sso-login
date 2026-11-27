<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use DOMElement;
use RuntimeException;
use Visus\AdminSsoLogin\Saml\Encryption\BlockEncryptionAlgorithm;
use Visus\AdminSsoLogin\Saml\Encryption\KeyTransportAlgorithm;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Encrypts an assertion of a test response for the service provider, as an identity provider does.
 *
 * The plaintext is the assertion as the document writes it, so it uses the namespace prefixes that the Response
 * declares. CBC uses the padding of XML Encryption, whose bytes before the last one are random.
 */
class SamlEncryptor
{
    /**
     * Replace an assertion with its EncryptedAssertion.
     *
     * @param DOMElement $assertion
     * @param string $certificate The service provider certificate, in PEM format
     * @param BlockEncryptionAlgorithm $algorithm
     * @param KeyTransportAlgorithm $transport
     * @param bool $isKeyInData True to put the EncryptedKey in the KeyInfo of the EncryptedData, else next to it
     * @param bool $isTampered True to change the last byte of the encrypted content
     * @return DOMElement The EncryptedAssertion element
     */
    public static function encrypt(
        DOMElement $assertion,
        string $certificate,
        BlockEncryptionAlgorithm $algorithm = BlockEncryptionAlgorithm::Aes256Gcm,
        KeyTransportAlgorithm $transport = KeyTransportAlgorithm::RsaOaepMgf1p,
        bool $isKeyInData = true,
        bool $isTampered = false
    ): DOMElement {
        $document = $assertion->ownerDocument;
        $plaintext = (string)$document->saveXML($assertion);
        $key = random_bytes($algorithm->getKeyLength());
        $content = $algorithm->isGcm()
            ? self::encryptGcm($plaintext, $algorithm, $key)
            : self::encryptCbc($plaintext, $algorithm, $key);
        if ($isTampered) {
            $content[strlen($content) - 1] = chr(ord($content[strlen($content) - 1]) ^ 1);
        }

        $padding = $transport === KeyTransportAlgorithm::Rsa15 ? OPENSSL_PKCS1_PADDING : OPENSSL_PKCS1_OAEP_PADDING;
        if (!openssl_public_encrypt($key, $encryptedKey, $certificate, $padding)) {
            throw new RuntimeException('The test cannot encrypt the key.');
        }

        $xenc = XmlNamespace::Encryption->value;
        $encrypted = $document->createElementNS(XmlNamespace::Assertion->value, 'saml:EncryptedAssertion');
        $data = $document->createElementNS($xenc, 'xenc:EncryptedData');
        $data->setAttribute('Type', 'http://www.w3.org/2001/04/xmlenc#Element');
        $encrypted->appendChild($data);
        $method = $document->createElementNS($xenc, 'xenc:EncryptionMethod');
        $method->setAttribute('Algorithm', $algorithm->value);
        $data->appendChild($method);

        $keyElement = $document->createElementNS($xenc, 'xenc:EncryptedKey');
        $keyMethod = $document->createElementNS($xenc, 'xenc:EncryptionMethod');
        $keyMethod->setAttribute('Algorithm', $transport->value);
        $keyElement->appendChild($keyMethod);
        $keyElement->appendChild($document->createElementNS($xenc, 'xenc:CipherData'))
            ->appendChild($document->createElementNS($xenc, 'xenc:CipherValue', base64_encode($encryptedKey)));
        if ($isKeyInData) {
            $data->appendChild($document->createElementNS(XmlNamespace::Signature->value, 'ds:KeyInfo'))
                ->appendChild($keyElement);
        }

        $data->appendChild($document->createElementNS($xenc, 'xenc:CipherData'))
            ->appendChild($document->createElementNS($xenc, 'xenc:CipherValue', base64_encode($content)));
        if (!$isKeyInData) {
            $encrypted->appendChild($keyElement);
        }

        $assertion->parentNode->replaceChild($encrypted, $assertion);

        return $encrypted;
    }

    /**
     * Encrypt with AES-GCM: the IV, the ciphertext, then the tag.
     *
     * @param string $plaintext
     * @param BlockEncryptionAlgorithm $algorithm
     * @param string $key
     */
    private static function encryptGcm(string $plaintext, BlockEncryptionAlgorithm $algorithm, string $key): string
    {
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt($plaintext, $algorithm->getOpensslCipher(), $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('The test cannot encrypt the assertion.');
        }

        return $iv . $ciphertext . $tag;
    }

    /**
     * Encrypt with AES-CBC and the padding of XML Encryption: the IV, then the ciphertext.
     *
     * @param string $plaintext
     * @param BlockEncryptionAlgorithm $algorithm
     * @param string $key
     */
    private static function encryptCbc(string $plaintext, BlockEncryptionAlgorithm $algorithm, string $key): string
    {
        $length = 16 - strlen($plaintext) % 16;
        $padded = $plaintext . random_bytes($length - 1) . chr($length);
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt(
            $padded,
            $algorithm->getOpensslCipher(),
            $key,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            $iv
        );
        if ($ciphertext === false) {
            throw new RuntimeException('The test cannot encrypt the assertion.');
        }

        return $iv . $ciphertext;
    }
}

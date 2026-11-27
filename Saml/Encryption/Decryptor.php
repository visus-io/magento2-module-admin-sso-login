<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

use DOMElement;
use DOMNameSpaceNode;
use DOMNode;
use DOMText;
use DOMXPath;
use OpenSSLAsymmetricKey;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Decrypts an encrypted SAML element, such as an EncryptedAssertion, with the private keys of the service provider.
 *
 * The decryptor accepts a narrow profile, the one of the SAML 2.0 encryption rules:
 * - one EncryptedData child, whose type is an element, with the content in a CipherValue
 * - content encrypted with AES-GCM or AES-CBC
 * - a content key in an EncryptedKey, inside the KeyInfo of the EncryptedData or next to it
 * - a content key encrypted with RSA-OAEP, with SHA-1 and MGF1 with SHA-1, as the IdPs send it
 *
 * The decryptor refuses RSA PKCS #1 v1.5, because it allows a padding oracle attack. It refuses an OAEP digest other
 * than SHA-1, because OpenSSL of PHP decrypts only this one. A SHA-1 digest inside OAEP is not a collision risk.
 *
 * All failures after the check of the structure have the same message. Thus the message does not tell an attacker
 * which part of a changed ciphertext failed, as a padding oracle attack on CBC needs. The plaintext must be one element
 * of the expected name. The decryptor loads it like a received document: it refuses a document type declaration.
 *
 * The decryptor does not check signatures. The caller verifies the signature of the decrypted element.
 */
readonly class Decryptor
{
    private const string ELEMENT_TYPE = 'http://www.w3.org/2001/04/xmlenc#Element';
    private const string SHA1 = 'http://www.w3.org/2000/09/xmldsig#sha1';
    private const string MGF1_SHA1 = 'http://www.w3.org/2009/xmlenc11#mgf1sha1';
    private const string XMLENC11_NAMESPACE = 'http://www.w3.org/2009/xmlenc11#';
    private const string FAILURE = 'No active service provider key decrypts the element, or its content is not valid.';

    /**
     * The name of the element that holds the plaintext while it loads, with the namespaces of the encrypted element.
     */
    private const string WRAPPER = 'visus-sso-decrypted';

    private const int GCM_IV_LENGTH = 12;
    private const int GCM_TAG_LENGTH = 16;
    private const int CBC_BLOCK_LENGTH = 16;

    /**
     * @param XmlLoader $xmlLoader
     */
    public function __construct(
        private XmlLoader $xmlLoader
    ) {
    }

    /**
     * Decrypt an encrypted element.
     *
     * @param DOMElement $encrypted The encrypted element, such as an EncryptedAssertion
     * @param string[] $privateKeys The private keys of the service provider, in PEM format
     * @param XmlNamespace $namespace The namespace of the element that the plaintext must be
     * @param string $name The local name of the element that the plaintext must be
     * @return DOMElement The decrypted element, in a document of its own
     * @throws DecryptionException
     */
    public function decrypt(
        DOMElement $encrypted,
        #[\SensitiveParameter] array $privateKeys,
        XmlNamespace $namespace,
        string $name
    ): DOMElement {
        $data = $this->getOnlyChild(
            $encrypted,
            XmlNamespace::Encryption,
            'EncryptedData',
            'The encrypted element must have exactly one EncryptedData.'
        );
        $type = $data->getAttribute('Type');
        if ($type !== '' && $type !== self::ELEMENT_TYPE) {
            throw new DecryptionException('The encrypted data is not an element.');
        }

        $algorithm = BlockEncryptionAlgorithm::tryFrom($this->getAlgorithm($data));
        if ($algorithm === null) {
            throw new DecryptionException(sprintf(
                'The module does not support the content encryption algorithm %s.',
                $this->getAlgorithm($data)
            ));
        }

        $content = $this->getCipherValue($data);
        $keyCiphers = array_map(
            fn (DOMElement $key): string => $this->getKeyCipher($key),
            $this->getEncryptedKeys($encrypted, $data)
        );
        if ($keyCiphers === []) {
            throw new DecryptionException('The encrypted data has no EncryptedKey.');
        }

        try {
            $plaintext = $this->decryptContent($content, $algorithm, $keyCiphers, $privateKeys);
        } finally {
            // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
            while (openssl_error_string() !== false) {
                continue;
            }
        }

        return ($plaintext === null ? null : $this->readElement($encrypted, $plaintext, $namespace, $name))
            ?? throw new DecryptionException(self::FAILURE);
    }

    /**
     * Get the encrypted keys of the encrypted data: those in its KeyInfo, then those next to it.
     *
     * @param DOMElement $encrypted
     * @param DOMElement $data
     * @return DOMElement[]
     */
    private function getEncryptedKeys(DOMElement $encrypted, DOMElement $data): array
    {
        $keys = [];
        foreach ($this->getChildren($data, XmlNamespace::Signature, 'KeyInfo') as $keyInfo) {
            array_push($keys, ...$this->getChildren($keyInfo, XmlNamespace::Encryption, 'EncryptedKey'));
        }

        return [...$keys, ...$this->getChildren($encrypted, XmlNamespace::Encryption, 'EncryptedKey')];
    }

    /**
     * Check the key transport of an encrypted key, and get its cipher value.
     *
     * @param DOMElement $key
     * @return string The encrypted key
     * @throws DecryptionException When the module does not support the key transport
     */
    private function getKeyCipher(DOMElement $key): string
    {
        $uri = $this->getAlgorithm($key);
        $algorithm = KeyTransportAlgorithm::tryFrom($uri);
        if (!$algorithm?->isSupported()) {
            throw new DecryptionException(sprintf('The module does not support the key transport algorithm %s.', $uri));
        }

        $method = $this->getOnlyChild(
            $key,
            XmlNamespace::Encryption,
            'EncryptionMethod',
            'The encrypted key must have one encryption method.'
        );
        $digest = $this->getChildren($method, XmlNamespace::Signature, 'DigestMethod')[0] ?? null;
        if ($digest !== null && $digest->getAttribute('Algorithm') !== self::SHA1) {
            throw new DecryptionException(sprintf(
                'The module does not support the OAEP digest %s. Use SHA-1.',
                $digest->getAttribute('Algorithm')
            ));
        }

        $mgf = $this->getNamespacedChildren($method, self::XMLENC11_NAMESPACE, 'MGF')[0] ?? null;
        if ($mgf !== null && ($algorithm !== KeyTransportAlgorithm::RsaOaep
                || $mgf->getAttribute('Algorithm') !== self::MGF1_SHA1)
        ) {
            throw new DecryptionException(sprintf(
                'The module does not support the OAEP mask generation function %s. Use MGF1 with SHA-1.',
                $mgf->getAttribute('Algorithm')
            ));
        }

        $params = $this->getChildren($method, XmlNamespace::Encryption, 'OAEPparams')[0] ?? null;
        if ($params !== null && trim($params->textContent) !== '') {
            throw new DecryptionException('The module does not support OAEP parameters.');
        }

        return $this->getCipherValue($key);
    }

    /**
     * Decrypt the content key with the first private key that can, then decrypt the content.
     *
     * @param string $content
     * @param BlockEncryptionAlgorithm $algorithm
     * @param string[] $keyCiphers
     * @param string[] $privateKeys
     * @return string|null Null when no key decrypts the content
     */
    private function decryptContent(
        string $content,
        BlockEncryptionAlgorithm $algorithm,
        array $keyCiphers,
        #[\SensitiveParameter] array $privateKeys
    ): ?string {
        foreach ($privateKeys as $pem) {
            $privateKey = openssl_pkey_get_private($pem);
            if (!$privateKey instanceof OpenSSLAsymmetricKey
                || (openssl_pkey_get_details($privateKey)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            ) {
                continue;
            }

            foreach ($keyCiphers as $keyCipher) {
                // OAEP detects a wrong private key, so the first key that decrypts is the key of the IdP.
                if (openssl_private_decrypt($keyCipher, $contentKey, $privateKey, OPENSSL_PKCS1_OAEP_PADDING)
                    && strlen($contentKey) === $algorithm->getKeyLength()
                ) {
                    return $this->decryptBlocks($content, $algorithm, $contentKey);
                }
            }
        }

        return null;
    }

    /**
     * Decrypt the content with the content key.
     *
     * @param string $content The IV, the ciphertext, and for GCM the authentication tag
     * @param BlockEncryptionAlgorithm $algorithm
     * @param string $contentKey
     * @return string|null Null when the content does not decrypt
     */
    private function decryptBlocks(
        string $content,
        BlockEncryptionAlgorithm $algorithm,
        #[\SensitiveParameter] string $contentKey
    ): ?string {
        if ($algorithm->isGcm()) {
            if (strlen($content) <= self::GCM_IV_LENGTH + self::GCM_TAG_LENGTH) {
                return null;
            }

            $plaintext = openssl_decrypt(
                substr($content, self::GCM_IV_LENGTH, -self::GCM_TAG_LENGTH),
                $algorithm->getOpensslCipher(),
                $contentKey,
                OPENSSL_RAW_DATA,
                substr($content, 0, self::GCM_IV_LENGTH),
                substr($content, -self::GCM_TAG_LENGTH)
            );

            return $plaintext === false ? null : $plaintext;
        }

        $ciphertext = substr($content, self::CBC_BLOCK_LENGTH);
        if ($ciphertext === '' || strlen($ciphertext) % self::CBC_BLOCK_LENGTH !== 0) {
            return null;
        }

        // XML Encryption padding is not PKCS #7: only the last byte, the length of the padding, is defined. Thus
        // OpenSSL keeps the padding, and the method removes it.
        $plaintext = openssl_decrypt(
            $ciphertext,
            $algorithm->getOpensslCipher(),
            $contentKey,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            substr($content, 0, self::CBC_BLOCK_LENGTH)
        );
        if ($plaintext === false || $plaintext === '') {
            return null;
        }

        $padding = ord($plaintext[strlen($plaintext) - 1]);

        return $padding >= 1 && $padding <= self::CBC_BLOCK_LENGTH ? substr($plaintext, 0, -$padding) : null;
    }

    /**
     * Load the plaintext, which must be one element of the expected name.
     *
     * The plaintext can use the namespace prefixes that the encrypted element has in scope, such as the saml prefix of
     * the Response. Thus the plaintext loads inside an element that declares them.
     *
     * @param DOMElement $encrypted
     * @param string $plaintext
     * @param XmlNamespace $namespace
     * @param string $name
     * @return DOMElement|null Null when the plaintext is not one such element
     */
    private function readElement(
        DOMElement $encrypted,
        string $plaintext,
        XmlNamespace $namespace,
        string $name
    ): ?DOMElement {
        $declarations = '';
        $xpath = new DOMXPath($encrypted->ownerDocument);
        foreach ($xpath->query('namespace::*', $encrypted) ?: [] as $declaration) {
            if ($declaration instanceof DOMNameSpaceNode && $declaration->nodeName !== 'xmlns:xml') {
                $declarations .= sprintf(
                    ' %s="%s"',
                    $declaration->nodeName,
                    // phpcs:ignore Magento2.Functions.DiscouragedFunction -- escapes a URI for an XML attribute
                    htmlspecialchars((string)$declaration->nodeValue, ENT_XML1 | ENT_QUOTES)
                );
            }
        }

        $document = $this->xmlLoader->load(
            '<' . self::WRAPPER . $declarations . '>' . $plaintext . '</' . self::WRAPPER . '>'
        );
        if ($document === null) {
            return null;
        }

        $elements = [];
        foreach ($document->documentElement->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $elements[] = $child;
            } elseif (!$child instanceof DOMText || trim($child->textContent) !== '') {
                return null;
            }
        }

        $element = $elements[0] ?? null;

        return count($elements) === 1
            && $element->namespaceURI === $namespace->value
            && $element->localName === $name
            ? $element
            : null;
    }

    /**
     * Get the algorithm URI of the EncryptionMethod child of an element.
     *
     * @param DOMElement $element
     * @throws DecryptionException When the element has no such child or more than one
     */
    private function getAlgorithm(DOMElement $element): string
    {
        return $this->getOnlyChild(
            $element,
            XmlNamespace::Encryption,
            'EncryptionMethod',
            sprintf('The %s element must have one encryption method.', $element->localName)
        )->getAttribute('Algorithm');
    }

    /**
     * Get the decoded CipherValue of an EncryptedData or an EncryptedKey.
     *
     * @param DOMElement $element
     * @throws DecryptionException When the element has no cipher value, or a cipher reference
     */
    private function getCipherValue(DOMElement $element): string
    {
        $cipherData = $this->getOnlyChild(
            $element,
            XmlNamespace::Encryption,
            'CipherData',
            sprintf('The %s element must have one CipherData.', $element->localName)
        );
        $value = $this->getOnlyChild(
            $cipherData,
            XmlNamespace::Encryption,
            'CipherValue',
            sprintf('The %s element must have its cipher value inline.', $element->localName)
        );

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $decoded = base64_decode((string)preg_replace('/\s+/', '', $value->textContent), true);
        if ($decoded === false || $decoded === '') {
            throw new DecryptionException(
                sprintf('The cipher value of the %s element is not valid.', $element->localName)
            );
        }

        return $decoded;
    }

    /**
     * Get the only child of an element with a name.
     *
     * @param DOMElement $parent
     * @param XmlNamespace $namespace
     * @param string $name
     * @param string $error
     * @throws DecryptionException When the element has no such child or more than one
     */
    private function getOnlyChild(DOMElement $parent, XmlNamespace $namespace, string $name, string $error): DOMElement
    {
        $children = $this->getChildren($parent, $namespace, $name);
        if (count($children) !== 1) {
            throw new DecryptionException($error);
        }

        return $children[0];
    }

    /**
     * Get the children of an element with a name.
     *
     * @param DOMNode $parent
     * @param XmlNamespace $namespace
     * @param string $name
     * @return DOMElement[]
     */
    private function getChildren(DOMNode $parent, XmlNamespace $namespace, string $name): array
    {
        return $this->getNamespacedChildren($parent, $namespace->value, $name);
    }

    /**
     * Get the children of an element with a namespace URI and a name.
     *
     * @param DOMNode $parent
     * @param string $namespace
     * @param string $name
     * @return DOMElement[]
     */
    private function getNamespacedChildren(DOMNode $parent, string $namespace, string $name): array
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $namespace && $child->localName === $name) {
                $children[] = $child;
            }
        }

        return $children;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

use DOMDocument;
use DOMElement;
use DOMNode;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * Verifies the enveloped XML signature of a SAML element.
 *
 * The verifier accepts a narrow profile, the one of the SAML 2.0 signature rules:
 * - one Signature, a direct child of the signed element
 * - exclusive canonicalization, without comments
 * - one Reference, whose URI is the ID of the signed element itself
 * - the enveloped signature transform, then exclusive canonicalization
 * - algorithms that a provider may use, so no SHA-1
 *
 * The signature must verify with one of the trusted certificates. The verifier never trusts the key in the KeyInfo of
 * the signature. The reference must point to the signed element, so a verified signature always covers the element that
 * the caller reads. The caller must still refuse documents with duplicate IDs.
 */
readonly class Verifier
{
    private const string EXCLUSIVE_C14N_NAMESPACE = 'http://www.w3.org/2001/10/xml-exc-c14n#';

    /**
     * @param Settings $settings
     * @param CertificateFormatter $certificateFormatter
     */
    public function __construct(
        private Settings $settings,
        private CertificateFormatter $certificateFormatter
    ) {
    }

    /**
     * Tell if an element has a signature of its own.
     *
     * @param DOMElement $element
     */
    public function isSigned(DOMElement $element): bool
    {
        return $this->getChildren($element, XmlNamespace::Signature, 'Signature') !== [];
    }

    /**
     * Verify the signature of an element.
     *
     * @param DOMElement $signed
     * @param string $certificates The trusted certificates, in PEM format
     * @throws SignatureException
     */
    public function verify(DOMElement $signed, string $certificates): void
    {
        $id = $signed->getAttribute('ID');
        if ($id === '') {
            throw new SignatureException('The signed element has no ID.');
        }

        $signature = $this->getOnlyChild($signed, 'Signature', 'The element must have exactly one signature.');
        $signedInfo = $this->getOnlyChild($signature, 'SignedInfo', 'The signature must have one SignedInfo.');
        $canonicalization = $this->getOnlyChild(
            $signedInfo,
            'CanonicalizationMethod',
            'The signature must have one canonicalization method.'
        );
        if ($canonicalization->getAttribute('Algorithm') !== CanonicalizationAlgorithm::ExclusiveC14n->value) {
            throw new SignatureException('The signature must use exclusive canonicalization without comments.');
        }

        $method = $this->getOnlyChild($signedInfo, 'SignatureMethod', 'The signature must have one method.');
        $algorithm = SignatureAlgorithm::tryFrom($method->getAttribute('Algorithm'));
        if ($algorithm === null || !$this->settings->isSignatureAlgorithmAllowed($algorithm->value)) {
            throw new SignatureException(sprintf(
                'The module does not accept the signature algorithm %s.',
                $method->getAttribute('Algorithm')
            ));
        }

        $reference = $this->getOnlyChild($signedInfo, 'Reference', 'The signature must have exactly one reference.');
        if ($reference->getAttribute('URI') !== '#' . $id) {
            throw new SignatureException('The signature does not reference the signed element.');
        }

        $this->checkDigest($signed, $reference);

        $value = $this->decode($this->getOnlyChild(
            $signature,
            'SignatureValue',
            'The signature must have one value.'
        )->textContent);
        $data = $signedInfo->C14N(true, false, null, $this->getPrefixList($canonicalization));
        if ($value === null || $data === false) {
            throw new SignatureException('The module cannot read the signature value.');
        }

        $this->checkSignature($data, $value, $algorithm, $certificates);
    }

    /**
     * Check the digest of a reference against the signed element.
     *
     * @param DOMElement $signed
     * @param DOMElement $reference
     * @throws SignatureException
     */
    private function checkDigest(DOMElement $signed, DOMElement $reference): void
    {
        $transforms = $this->getChildren(
            $this->getOnlyChild($reference, 'Transforms', 'The reference must have transforms.'),
            XmlNamespace::Signature,
            'Transform'
        );
        $algorithms = array_map(static fn (DOMElement $transform): string
            => $transform->getAttribute('Algorithm'), $transforms);
        if ($algorithms !== [
            CanonicalizationAlgorithm::EnvelopedSignature->value,
            CanonicalizationAlgorithm::ExclusiveC14n->value,
        ]) {
            throw new SignatureException(
                'The reference must use the enveloped signature transform, then exclusive canonicalization.'
            );
        }

        $method = $this->getOnlyChild($reference, 'DigestMethod', 'The reference must have one digest method.');
        $algorithm = DigestAlgorithm::tryFrom($method->getAttribute('Algorithm'));
        if ($algorithm === null || !$this->settings->isDigestAlgorithmAllowed($algorithm->value)) {
            throw new SignatureException(sprintf(
                'The module does not accept the digest algorithm %s.',
                $method->getAttribute('Algorithm')
            ));
        }

        $expected = $this->decode(
            $this->getOnlyChild($reference, 'DigestValue', 'The reference must have one digest value.')->textContent
        );

        // The enveloped signature transform: digest a copy of the element without its signature.
        $copy = $this->copyWithoutSignature($signed);
        $canonical = $copy->C14N(true, false, null, $this->getPrefixList($transforms[1]));
        if ($expected === null || $canonical === false
            || !hash_equals($expected, hash($algorithm->getHashAlgorithm(), $canonical, true))
        ) {
            throw new SignatureException('The digest of the signed element does not match.');
        }
    }

    /**
     * Check a signature value with each trusted certificate, until one verifies it.
     *
     * @param string $data
     * @param string $value
     * @param SignatureAlgorithm $algorithm
     * @param string $certificates
     * @throws SignatureException
     */
    private function checkSignature(
        string $data,
        string $value,
        SignatureAlgorithm $algorithm,
        string $certificates
    ): void {
        $pems = $this->certificateFormatter->split($certificates);
        if ($pems === []) {
            throw new SignatureException('The identity provider has no signing certificate.');
        }

        try {
            foreach ($pems as $pem) {
                // A certificate that the module saved before it accepted only RSA certificates can contain an EC key.
                $key = openssl_pkey_get_public($pem);
                if ($key === false || (openssl_pkey_get_details($key)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
                    continue;
                }

                if (openssl_verify($data, $value, $key, $algorithm->getOpensslAlgorithm()) === 1) {
                    return;
                }
            }
        } finally {
            // Clear the OpenSSL error queue, so a later OpenSSL call does not report these errors.
            while (openssl_error_string() !== false) {
                continue;
            }
        }

        throw new SignatureException('The signature does not verify with a certificate of the identity provider.');
    }

    /**
     * Get a copy of an element, in a copy of its document, without the signature of the element.
     *
     * The copy keeps the ancestors of the element, so the canonical form includes the namespaces that the element
     * inherits.
     *
     * @param DOMElement $element
     */
    private function copyWithoutSignature(DOMElement $element): DOMElement
    {
        $path = [];
        for ($node = $element; $node->parentNode !== null; $node = $node->parentNode) {
            $index = 0;
            for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
                $index++;
            }

            $path[] = $index;
        }

        /** @var DOMDocument $document */
        $document = $element->ownerDocument->cloneNode(true);
        $copy = $document;
        foreach (array_reverse($path) as $index) {
            $copy = $copy->childNodes->item($index);
        }

        /** @var DOMElement $copy */
        foreach ($this->getChildren($copy, XmlNamespace::Signature, 'Signature') as $signature) {
            $copy->removeChild($signature);
        }

        return $copy;
    }

    /**
     * Get the prefixes of the InclusiveNamespaces child of a canonicalization element.
     *
     * @param DOMElement $element
     * @return string[]|null
     */
    private function getPrefixList(DOMElement $element): ?array
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement
                && $child->namespaceURI === self::EXCLUSIVE_C14N_NAMESPACE
                && $child->localName === 'InclusiveNamespaces'
            ) {
                $prefixes = preg_split('/\s+/', trim($child->getAttribute('PrefixList')), -1, PREG_SPLIT_NO_EMPTY);

                return $prefixes ?: null;
            }
        }

        return null;
    }

    /**
     * Get the only child of an element in the signature namespace.
     *
     * @param DOMElement $parent
     * @param string $name
     * @param string $error
     * @throws SignatureException When the element has no such child or more than one
     */
    private function getOnlyChild(DOMElement $parent, string $name, string $error): DOMElement
    {
        $children = $this->getChildren($parent, XmlNamespace::Signature, $name);
        if (count($children) !== 1) {
            throw new SignatureException($error);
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
        $children = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement
                && $child->namespaceURI === $namespace->value
                && $child->localName === $name
            ) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * Decode a base64 value that may contain white space.
     *
     * @param string $value
     */
    private function decode(string $value): ?string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $decoded = base64_decode((string)preg_replace('/\s+/', '', $value), true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }
}

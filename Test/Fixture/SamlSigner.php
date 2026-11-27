<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use DOMElement;
use RuntimeException;
use Visus\AdminSsoLogin\Saml\Signature\CanonicalizationAlgorithm;
use Visus\AdminSsoLogin\Saml\Signature\DigestAlgorithm;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Signs SAML elements in tests, the way an identity provider does.
 */
class SamlSigner
{
    /**
     * Create a key pair and a self-signed certificate.
     *
     * @param bool $ec Create an EC P-256 key, which the module refuses, instead of an RSA key
     * @return array{string,string} The private key and the certificate, in PEM format
     */
    public static function createKeyPair(bool $ec = false): array
    {
        $key = openssl_pkey_new($ec
            ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'Test IdP'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($request, null, $key, 365, ['digest_alg' => 'sha256'], 1);
        if ($key === false || $certificate === false
            || !openssl_pkey_export($key, $privateKey)
            || !openssl_x509_export($certificate, $certificatePem)
        ) {
            throw new RuntimeException('The test cannot create the key pair.');
        }

        return [$privateKey, $certificatePem];
    }

    /**
     * Sign an element with an enveloped signature, placed after its Issuer.
     *
     * @param DOMElement $element
     * @param string $privateKey
     * @param SignatureAlgorithm $algorithm
     * @param DigestAlgorithm $digest
     * @return DOMElement The Signature element
     */
    public static function sign(
        DOMElement $element,
        string $privateKey,
        SignatureAlgorithm $algorithm = SignatureAlgorithm::RsaSha256,
        DigestAlgorithm $digest = DigestAlgorithm::Sha256
    ): DOMElement {
        $document = $element->ownerDocument;
        $ds = XmlNamespace::Signature->value;
        $digestValue = base64_encode(hash($digest->getHashAlgorithm(), $element->C14N(true, false), true));

        $signature = $document->createElementNS($ds, 'ds:Signature');
        $issuer = null;
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'Issuer') {
                $issuer = $child;
            }
        }

        $element->insertBefore($signature, $issuer?->nextSibling ?? $element->firstChild);

        $signedInfo = $signature->appendChild($document->createElementNS($ds, 'ds:SignedInfo'));
        $signedInfo->appendChild($document->createElementNS($ds, 'ds:CanonicalizationMethod'))
            ->setAttribute('Algorithm', CanonicalizationAlgorithm::ExclusiveC14n->value);
        $signedInfo->appendChild($document->createElementNS($ds, 'ds:SignatureMethod'))
            ->setAttribute('Algorithm', $algorithm->value);
        $reference = $signedInfo->appendChild($document->createElementNS($ds, 'ds:Reference'));
        $reference->setAttribute('URI', '#' . $element->getAttribute('ID'));
        $transforms = $reference->appendChild($document->createElementNS($ds, 'ds:Transforms'));
        $algorithms = [CanonicalizationAlgorithm::EnvelopedSignature, CanonicalizationAlgorithm::ExclusiveC14n];
        foreach ($algorithms as $transform) {
            $transforms->appendChild($document->createElementNS($ds, 'ds:Transform'))
                ->setAttribute('Algorithm', $transform->value);
        }

        $reference->appendChild($document->createElementNS($ds, 'ds:DigestMethod'))
            ->setAttribute('Algorithm', $digest->value);
        $reference->appendChild($document->createElementNS($ds, 'ds:DigestValue', $digestValue));

        if (!openssl_sign(
            $signedInfo->C14N(true, false),
            $value,
            $privateKey,
            $algorithm->getOpensslAlgorithm()
        )) {
            throw new RuntimeException('The test cannot sign the element.');
        }

        $signature->appendChild($document->createElementNS($ds, 'ds:SignatureValue', base64_encode($value)));

        return $signature;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Saml\Signature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Signature\DigestAlgorithm;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;
use Visus\AdminSsoLogin\Saml\Signature\SignatureException;
use Visus\AdminSsoLogin\Saml\Signature\Verifier;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Test\Fixture\SamlResponseBuilder;
use Visus\AdminSsoLogin\Test\Fixture\SamlSigner;

class VerifierTest extends TestCase
{
    private const string FILES = __DIR__ . '/../../_files/saml/';

    /**
     * @var array{string,string}|null
     */
    private static ?array $rsa = null;

    /**
     * @param string $file
     * @param string $query The XPath of the signed element
     */
    #[DataProvider('xmlseclibsProvider')]
    public function testVerifyAcceptsSignatureOfIndependentSigner(string $file, string $query): void
    {
        $document = new XmlLoader()->load((string)file_get_contents(self::FILES . $file));

        $this->createVerifier()->verify(
            $this->find($document, $query),
            (string)file_get_contents(self::FILES . 'xmlseclibs-idp.crt')
        );

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function xmlseclibsProvider(): array
    {
        return [
            'assertion' => ['xmlseclibs-assertion-signed.xml', '/samlp:Response/saml:Assertion'],
            'response' => ['xmlseclibs-both-signed.xml', '/samlp:Response'],
            'assertion inside signed response' => ['xmlseclibs-both-signed.xml', '/samlp:Response/saml:Assertion'],
        ];
    }

    public function testVerifyRefusesTamperedIndependentSignature(): void
    {
        $xml = str_replace(
            'ada@example.com',
            'eve@example.com',
            (string)file_get_contents(self::FILES . 'xmlseclibs-assertion-signed.xml')
        );
        $document = new XmlLoader()->load($xml);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('digest');

        $this->createVerifier()->verify(
            $this->find($document, '/samlp:Response/saml:Assertion'),
            (string)file_get_contents(self::FILES . 'xmlseclibs-idp.crt')
        );
    }

    /**
     * @param SignatureAlgorithm $algorithm
     * @param DigestAlgorithm $digest
     */
    #[DataProvider('algorithmProvider')]
    public function testVerifyAcceptsAllowedAlgorithms(SignatureAlgorithm $algorithm, DigestAlgorithm $digest): void
    {
        [$key, $certificate] = self::getRsa();
        $document = $this->createResponse();
        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), $key, $algorithm, $digest);

        $this->createVerifier()->verify(SamlResponseBuilder::getAssertion($this->reload($document)), $certificate);

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string,array{SignatureAlgorithm,DigestAlgorithm}>
     */
    public static function algorithmProvider(): array
    {
        return [
            'rsa-sha256' => [SignatureAlgorithm::RsaSha256, DigestAlgorithm::Sha256],
            'rsa-sha512' => [SignatureAlgorithm::RsaSha512, DigestAlgorithm::Sha512],
        ];
    }

    public function testVerifyRejectsEcCertificate(): void
    {
        // OpenSSL signs with an EC key under an RSA algorithm name, so only the key type shows the difference.
        [$key, $certificate] = SamlSigner::createKeyPair(true);
        $document = $this->createResponse();
        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), $key);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('does not verify with a certificate');

        $this->createVerifier()->verify(SamlResponseBuilder::getAssertion($this->reload($document)), $certificate);
    }

    public function testVerifyTriesEachTrustedCertificate(): void
    {
        [$key, $certificate] = self::getRsa();
        [, $other] = SamlSigner::createKeyPair();
        $document = $this->createResponse();
        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), $key);

        $this->createVerifier()->verify(SamlResponseBuilder::getAssertion($document), $other . $certificate);

        $this->addToAssertionCount(1);
    }

    /**
     * @param callable(DOMElement,DOMElement):void $change Changes the signed assertion and its signature
     * @param string $message
     */
    #[DataProvider('invalidProvider')]
    public function testVerifyRefusesInvalidSignature(callable $change, string $message): void
    {
        [$key, $certificate] = self::getRsa();
        $document = $this->createResponse();
        $assertion = SamlResponseBuilder::getAssertion($document);
        $signature = SamlSigner::sign($assertion, $key);
        $change($assertion, $signature);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage($message);

        $this->createVerifier()->verify($assertion, $certificate);
    }

    /**
     * @return array<string,array{callable(DOMElement,DOMElement):void,string}>
     */
    public static function invalidProvider(): array
    {
        $ds = XmlNamespace::Signature->value;
        $first = static fn (DOMElement $parent, string $name): DOMElement
            => $parent->getElementsByTagNameNS($ds, $name)->item(0);

        return [
            'changed name ID' => [
                static function (DOMElement $assertion): void {
                    $nameId = $assertion->getElementsByTagNameNS(XmlNamespace::Assertion->value, 'NameID')->item(0);
                    $nameId->textContent = 'eve@example.com';
                },
                'digest',
            ],
            'changed signed info' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'DigestValue')->textContent = base64_encode(
                        hash('sha256', 'other', true)
                    );
                },
                'digest',
            ],
            'reference to another element' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'Reference')->setAttribute('URI', '#_other');
                },
                'does not reference',
            ],
            'empty reference' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'Reference')->setAttribute('URI', '');
                },
                'does not reference',
            ],
            'second reference' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $reference = $first($signature, 'Reference');
                    $reference->parentNode->appendChild($reference->cloneNode(true));
                },
                'exactly one reference',
            ],
            'second signature' => [
                static function (DOMElement $assertion, DOMElement $signature): void {
                    $assertion->appendChild($signature->cloneNode(true));
                },
                'exactly one signature',
            ],
            'missing signature' => [
                static function (DOMElement $assertion, DOMElement $signature): void {
                    $assertion->removeChild($signature);
                },
                'exactly one signature',
            ],
            'extra transform' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first, $ds): void {
                    $transform = $first($signature, 'Transforms')
                        ->appendChild($signature->ownerDocument->createElementNS($ds, 'ds:Transform'));
                    $transform->setAttribute('Algorithm', 'http://www.w3.org/TR/1999/REC-xpath-19991116');
                },
                'enveloped signature transform',
            ],
            'inclusive canonicalization' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'CanonicalizationMethod')
                        ->setAttribute('Algorithm', 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315');
                },
                'exclusive canonicalization',
            ],
            'canonicalization with comments' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'CanonicalizationMethod')
                        ->setAttribute('Algorithm', 'http://www.w3.org/2001/10/xml-exc-c14n#WithComments');
                },
                'exclusive canonicalization',
            ],
            'sha-1 signature' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'SignatureMethod')
                        ->setAttribute('Algorithm', SignatureAlgorithm::RsaSha1->value);
                },
                'does not accept',
            ],
            'ecdsa signature' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'SignatureMethod')
                        ->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256');
                },
                'does not accept',
            ],
            'sha-1 digest' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $first($signature, 'DigestMethod')->setAttribute('Algorithm', DigestAlgorithm::Sha1->value);
                },
                'does not accept',
            ],
            'changed signature value' => [
                static function (DOMElement $assertion, DOMElement $signature) use ($first): void {
                    $value = $first($signature, 'SignatureValue');
                    $value->textContent = base64_encode(strrev((string)base64_decode($value->textContent)));
                },
                'does not verify',
            ],
            'element without ID' => [
                static function (DOMElement $assertion): void {
                    $assertion->removeAttribute('ID');
                },
                'no ID',
            ],
        ];
    }

    public function testVerifyRefusesSignatureOfUntrustedKey(): void
    {
        [$key] = SamlSigner::createKeyPair();
        [, $certificate] = self::getRsa();
        $document = $this->createResponse();
        $assertion = SamlResponseBuilder::getAssertion($document);
        SamlSigner::sign($assertion, $key);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('does not verify');

        $this->createVerifier()->verify($assertion, $certificate);
    }

    public function testVerifyRefusesProviderWithoutCertificate(): void
    {
        [$key] = self::getRsa();
        $document = $this->createResponse();
        $assertion = SamlResponseBuilder::getAssertion($document);
        SamlSigner::sign($assertion, $key);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('no signing certificate');

        $this->createVerifier()->verify($assertion, '');
    }

    public function testIsSignedLooksAtOwnSignatureOnly(): void
    {
        [$key] = self::getRsa();
        $document = $this->createResponse();
        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), $key);
        $verifier = $this->createVerifier();

        $this->assertTrue($verifier->isSigned(SamlResponseBuilder::getAssertion($document)));
        $this->assertFalse($verifier->isSigned($document->documentElement));
    }

    /**
     * @return array{string,string}
     */
    private static function getRsa(): array
    {
        return self::$rsa ??= SamlSigner::createKeyPair();
    }

    /**
     * @return DOMDocument
     */
    private function createResponse(): DOMDocument
    {
        return new SamlResponseBuilder('https://sp.test/acs', 'https://sp.test/entity')->build();
    }

    /**
     * Serialize and load a document again, as the ACS receives it.
     *
     * @param DOMDocument $document
     */
    private function reload(DOMDocument $document): DOMDocument
    {
        return new XmlLoader()->load((string)$document->saveXML());
    }

    /**
     * @param DOMDocument|null $document
     * @param string $query
     */
    private function find(?DOMDocument $document, string $query): DOMElement
    {
        $this->assertNotNull($document);

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('samlp', XmlNamespace::Protocol->value);
        $xpath->registerNamespace('saml', XmlNamespace::Assertion->value);
        $element = $xpath->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $element);

        return $element;
    }

    /**
     * @return Verifier
     */
    private function createVerifier(): Verifier
    {
        return new Verifier(new Settings(), new CertificateFormatter());
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Saml\Metadata;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Metadata\AttributeConsumingService;
use Visus\AdminSsoLogin\Saml\Metadata\ContactPerson;
use Visus\AdminSsoLogin\Saml\Metadata\ContactType;
use Visus\AdminSsoLogin\Saml\Metadata\Endpoint;
use Visus\AdminSsoLogin\Saml\Metadata\EntityDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\IndexedEndpoint;
use Visus\AdminSsoLogin\Saml\Metadata\KeyDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\KeyUse;
use Visus\AdminSsoLogin\Saml\Metadata\LocalizedString;
use Visus\AdminSsoLogin\Saml\Metadata\Organization;
use Visus\AdminSsoLogin\Saml\Metadata\Parser;
use Visus\AdminSsoLogin\Saml\Metadata\RequestedAttribute;
use Visus\AdminSsoLogin\Saml\Metadata\SpSsoDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\Writer;
use Visus\AdminSsoLogin\Saml\Signature\KeyInfo;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

class WriterTest extends TestCase
{
    public function testWriteServiceProviderRoleInSchemaOrder(): void
    {
        $xpath = $this->write(new EntityDescriptor(
            'https://sp.example.com/entity',
            spSsoDescriptors: [
                new SpSsoDescriptor(
                    [XmlNamespace::Protocol->value],
                    [new IndexedEndpoint(Binding::HttpPost->value, 'https://sp.example.com/acs', 0, true)],
                    [
                        new KeyDescriptor(new KeyInfo(['QUJD'], 'main'), KeyUse::Signing),
                        new KeyDescriptor(
                            new KeyInfo(['REVG']),
                            KeyUse::Encryption,
                            ['http://www.w3.org/2009/xmlenc11#rsa-oaep']
                        ),
                    ],
                    [new Endpoint(Binding::HttpRedirect->value, 'https://sp.example.com/slo')],
                    ['urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'],
                    [
                        new AttributeConsumingService(
                            1,
                            [new LocalizedString('Magento Admin', 'en')],
                            [new RequestedAttribute('mail', isRequired: true, values: ['a<b'])]
                        ),
                    ],
                    true,
                    false,
                    validUntil: new DateTimeImmutable('2030-01-02 03:04:05', new DateTimeZone('America/New_York'))
                ),
            ]
        ));

        $sp = '/md:EntityDescriptor/md:SPSSODescriptor';
        $this->assertSame('https://sp.example.com/entity', $xpath->evaluate('string(/md:EntityDescriptor/@entityID)'));
        $this->assertSame(XmlNamespace::Protocol->value, $xpath->evaluate("string($sp/@protocolSupportEnumeration)"));
        $this->assertSame('true', $xpath->evaluate("string($sp/@AuthnRequestsSigned)"));
        $this->assertSame('false', $xpath->evaluate("string($sp/@WantAssertionsSigned)"));
        $this->assertSame('2030-01-02T08:04:05Z', $xpath->evaluate("string($sp/@validUntil)"));
        $this->assertSame(
            ['KeyDescriptor', 'KeyDescriptor', 'SingleLogoutService', 'NameIDFormat', 'AssertionConsumerService',
                'AttributeConsumingService'],
            array_map(static fn ($node): string => $node->localName, iterator_to_array($xpath->query("$sp/*")))
        );
        $this->assertSame('signing', $xpath->evaluate("string($sp/md:KeyDescriptor[1]/@use)"));
        $this->assertSame('main', $xpath->evaluate("string($sp/md:KeyDescriptor[1]/ds:KeyInfo/ds:KeyName)"));
        $this->assertSame(
            'QUJD',
            $xpath->evaluate("string($sp/md:KeyDescriptor[1]/ds:KeyInfo/ds:X509Data/ds:X509Certificate)")
        );
        $this->assertSame(
            'http://www.w3.org/2009/xmlenc11#rsa-oaep',
            $xpath->evaluate("string($sp/md:KeyDescriptor[2]/md:EncryptionMethod/@Algorithm)")
        );
        $this->assertSame('0', $xpath->evaluate("string($sp/md:AssertionConsumerService/@index)"));
        $this->assertSame('true', $xpath->evaluate("string($sp/md:AssertionConsumerService/@isDefault)"));
        $this->assertSame(
            'https://sp.example.com/acs',
            $xpath->evaluate("string($sp/md:AssertionConsumerService/@Location)")
        );
        $this->assertSame('en', $xpath->evaluate("string($sp/md:AttributeConsumingService/md:ServiceName/@xml:lang)"));
        $this->assertSame(
            'a<b',
            $xpath->evaluate("string($sp/md:AttributeConsumingService/md:RequestedAttribute/saml:AttributeValue)")
        );
    }

    public function testWriteLeavesOutNullAttributes(): void
    {
        $xpath = $this->write(new EntityDescriptor(
            'https://sp.example.com/entity',
            spSsoDescriptors: [
                new SpSsoDescriptor(
                    [XmlNamespace::Protocol->value],
                    [new IndexedEndpoint(Binding::HttpPost->value, 'https://sp.example.com/acs', 0)]
                ),
            ]
        ));

        $this->assertSame(0.0, $xpath->evaluate('count(//@AuthnRequestsSigned | //@WantAssertionsSigned)'));
        $this->assertSame(0.0, $xpath->evaluate('count(//@validUntil | //@ID | //@isDefault | //@errorURL)'));
        $this->assertSame(0.0, $xpath->evaluate('count(//md:KeyDescriptor | //md:NameIDFormat)'));
    }

    public function testWriteOrganizationAndContactsAfterRoles(): void
    {
        $xpath = $this->write(new EntityDescriptor(
            'https://sp.example.com/entity',
            spSsoDescriptors: [
                new SpSsoDescriptor(
                    [XmlNamespace::Protocol->value],
                    [new IndexedEndpoint(Binding::HttpPost->value, 'https://sp.example.com/acs', 0)]
                ),
            ],
            organization: new Organization(
                [new LocalizedString('Example', 'en')],
                [new LocalizedString('Example Inc.', 'en')],
                [new LocalizedString('https://example.com', 'en')]
            ),
            contactPersons: [
                new ContactPerson(ContactType::Technical, givenName: 'Ada', emailAddresses: ['mailto:ada@example.com']),
            ]
        ));

        $this->assertSame(
            ['SPSSODescriptor', 'Organization', 'ContactPerson'],
            array_map(
                static fn ($node): string => $node->localName,
                iterator_to_array($xpath->query('/md:EntityDescriptor/*'))
            )
        );
        $this->assertSame('technical', $xpath->evaluate('string(//md:ContactPerson/@contactType)'));
        $this->assertSame(['GivenName', 'EmailAddress'], array_map(
            static fn ($node): string => $node->localName,
            iterator_to_array($xpath->query('//md:ContactPerson/*'))
        ));
    }

    public function testParserReadsWrittenDocument(): void
    {
        $xml = new Writer()->write(new EntityDescriptor(
            'https://sp.example.com/entity',
            spSsoDescriptors: [
                new SpSsoDescriptor(
                    [XmlNamespace::Protocol->value],
                    [new IndexedEndpoint(Binding::HttpPost->value, 'https://sp.example.com/acs', 0)]
                ),
            ]
        ));

        $entities = new Parser(new XmlLoader())->parse($xml);

        $this->assertCount(1, $entities);
        $this->assertSame('https://sp.example.com/entity', $entities[0]->entityId);
    }

    /**
     * Write an entity, and get an XPath of the document.
     *
     * @param EntityDescriptor $entity
     */
    private function write(EntityDescriptor $entity): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML(new Writer()->write($entity)));

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('md', XmlNamespace::Metadata->value);
        $xpath->registerNamespace('ds', XmlNamespace::Signature->value);
        $xpath->registerNamespace('saml', XmlNamespace::Assertion->value);

        return $xpath;
    }
}

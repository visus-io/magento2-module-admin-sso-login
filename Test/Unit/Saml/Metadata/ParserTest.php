<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Saml\Metadata;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Metadata\KeyUse;
use Visus\AdminSsoLogin\Saml\Metadata\Parser;
use Visus\AdminSsoLogin\Saml\XmlLoader;

class ParserTest extends TestCase
{
    private const string IDP = <<<'XML'
<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
                     xmlns:ds="http://www.w3.org/2000/09/xmldsig#"
                     entityID="https://idp.example.com/saml" ID="_meta">
    <md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"
                         WantAuthnRequestsSigned="true">
        <md:KeyDescriptor use="signing">
            <ds:KeyInfo>
                <ds:KeyName>main</ds:KeyName>
                <ds:X509Data>
                    <ds:X509Certificate>
                        QUJD
                        REVG
                    </ds:X509Certificate>
                </ds:X509Data>
            </ds:KeyInfo>
        </md:KeyDescriptor>
        <md:KeyDescriptor use="encryption">
            <ds:KeyInfo><ds:X509Data><ds:X509Certificate>R0hJ</ds:X509Certificate></ds:X509Data></ds:KeyInfo>
            <md:EncryptionMethod Algorithm="http://www.w3.org/2009/xmlenc11#rsa-oaep"/>
        </md:KeyDescriptor>
        <md:SingleLogoutService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
                                Location="https://idp.example.com/slo"/>
        <md:NameIDFormat>urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress</md:NameIDFormat>
        <md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
                                Location="https://idp.example.com/sso/post"/>
        <md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
                                Location="https://idp.example.com/sso/redirect"/>
    </md:IDPSSODescriptor>
    <md:Organization>
        <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
        <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
        <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
    </md:Organization>
</md:EntityDescriptor>
XML;

    /**
     * @var Parser
     */
    private Parser $parser;

    #[\Override]
    protected function setUp(): void
    {
        $this->parser = new Parser(new XmlLoader());
    }

    public function testParseReadsIdentityProviderRole(): void
    {
        $entities = $this->parser->parse(self::IDP);

        $this->assertCount(1, $entities);

        $entity = $entities[0];
        $this->assertSame('https://idp.example.com/saml', $entity->entityId);
        $this->assertSame('_meta', $entity->id);
        $this->assertSame('Example Inc.', $entity->organization?->displayNames[0]->value);
        $this->assertSame('en', $entity->organization?->displayNames[0]->lang);

        $this->assertCount(1, $entity->idpSsoDescriptors);

        $idp = $entity->idpSsoDescriptors[0];
        $this->assertSame(['urn:oasis:names:tc:SAML:2.0:protocol'], $idp->protocolSupportEnumeration);
        $this->assertTrue($idp->wantAuthnRequestsSigned);
        $this->assertSame(['urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'], $idp->nameIdFormats);

        $this->assertCount(2, $idp->singleSignOnServices);
        $this->assertSame(Binding::HttpRedirect->value, $idp->singleSignOnServices[1]->binding);
        $this->assertSame('https://idp.example.com/sso/redirect', $idp->singleSignOnServices[1]->location);
        $this->assertSame('https://idp.example.com/slo', $idp->singleLogoutServices[0]->location);

        $this->assertCount(2, $idp->keyDescriptors);
        $this->assertSame(KeyUse::Signing, $idp->keyDescriptors[0]->use);
        $this->assertSame(['QUJDREVG'], $idp->keyDescriptors[0]->keyInfo->x509Certificates);
        $this->assertSame('main', $idp->keyDescriptors[0]->keyInfo->keyName);
        $this->assertSame(KeyUse::Encryption, $idp->keyDescriptors[1]->use);
        $this->assertSame(
            ['http://www.w3.org/2009/xmlenc11#rsa-oaep'],
            $idp->keyDescriptors[1]->encryptionMethods
        );
    }

    public function testParseReadsEachEntityOfNestedAggregate(): void
    {
        $xml = '<md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata">'
            . '<md:EntityDescriptor entityID="https://one.example.com"/>'
            . '<md:EntitiesDescriptor><md:EntityDescriptor entityID="https://two.example.com"/></md:EntitiesDescriptor>'
            . '</md:EntitiesDescriptor>';

        $entities = $this->parser->parse($xml);

        $this->assertSame(
            ['https://one.example.com', 'https://two.example.com'],
            array_map(static fn ($entity): string => $entity->entityId, $entities)
        );
        $this->assertSame([], $entities[0]->idpSsoDescriptors);
        $this->assertNull($entities[0]->organization);
    }

    public function testParseSkipsEntityWithoutEntityIdInAggregate(): void
    {
        $xml = '<md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata">'
            . '<md:EntityDescriptor entityID=" "/>'
            . '<md:EntityDescriptor entityID="https://one.example.com"/>'
            . '</md:EntitiesDescriptor>';

        $entities = $this->parser->parse($xml);

        $this->assertCount(1, $entities);
        $this->assertSame('https://one.example.com', $entities[0]->entityId);
    }

    public function testParseIgnoresUnknownKeyUseAndBooleanValue(): void
    {
        $xml = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://idp">'
            . '<md:IDPSSODescriptor protocolSupportEnumeration="a  b" WantAuthnRequestsSigned="maybe">'
            . '<md:KeyDescriptor use="other"/></md:IDPSSODescriptor></md:EntityDescriptor>';

        $idp = $this->parser->parse($xml)[0]->idpSsoDescriptors[0];

        $this->assertSame(['a', 'b'], $idp->protocolSupportEnumeration);
        $this->assertNull($idp->wantAuthnRequestsSigned);
        $this->assertNull($idp->keyDescriptors[0]->use);
        $this->assertSame([], $idp->attributes);
    }

    public function testParseReadsClaimsOfferedByWsFederationRoles(): void
    {
        $xml = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xmlns:fed="http://docs.oasis-open.org/wsfed/federation/200706"'
            . ' xmlns:auth="http://docs.oasis-open.org/wsfed/authorization/200706" entityID="https://sts">'
            . '<md:RoleDescriptor xsi:type="fed:SecurityTokenServiceType"><fed:ClaimTypesOffered>'
            . '<auth:ClaimType Uri="http://claims/emailaddress">'
            . '<auth:DisplayName>Email</auth:DisplayName></auth:ClaimType>'
            . '<auth:ClaimType Uri="http://claims/groups"/>'
            . '</fed:ClaimTypesOffered></md:RoleDescriptor>'
            . '<md:RoleDescriptor xsi:type="fed:ApplicationServiceType"><fed:ClaimTypesOffered>'
            . '<auth:ClaimType Uri="http://claims/groups"/><auth:ClaimType Uri=" "/>'
            . '</fed:ClaimTypesOffered></md:RoleDescriptor>'
            . '</md:EntityDescriptor>';

        $claims = $this->parser->parse($xml)[0]->offeredClaims;

        $this->assertCount(2, $claims);
        $this->assertSame('http://claims/emailaddress', $claims[0]->name);
        $this->assertSame('Email', $claims[0]->friendlyName);
        $this->assertSame('http://claims/groups', $claims[1]->name);
        $this->assertNull($claims[1]->friendlyName);
    }

    public function testParseReadsAttributesOfIdentityProviderRole(): void
    {
        $xml = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"'
            . ' xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" entityID="https://idp">'
            . '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
            . '<saml:Attribute Name="urn:oid:0.9.2342.19200300.100.1.3" FriendlyName="mail"'
            . ' NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"/>'
            . '<saml:Attribute Name="groups"><saml:AttributeValue> admins </saml:AttributeValue>'
            . '<saml:AttributeValue/></saml:Attribute>'
            . '<saml:Attribute Name=" "/>'
            . '</md:IDPSSODescriptor></md:EntityDescriptor>';

        $attributes = $this->parser->parse($xml)[0]->idpSsoDescriptors[0]->attributes;

        $this->assertCount(2, $attributes);
        $this->assertSame('urn:oid:0.9.2342.19200300.100.1.3', $attributes[0]->name);
        $this->assertSame('mail', $attributes[0]->friendlyName);
        $this->assertSame('urn:oasis:names:tc:SAML:2.0:attrname-format:uri', $attributes[0]->nameFormat);
        $this->assertSame([], $attributes[0]->values);
        $this->assertSame('groups', $attributes[1]->name);
        $this->assertNull($attributes[1]->friendlyName);
        $this->assertSame(['admins'], $attributes[1]->values);
    }

    /**
     * @param string $xml
     * @param string $message
     */
    #[DataProvider('invalidDocumentProvider')]
    public function testParseRejectsDocumentThatIsNotMetadata(string $xml, string $message): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($message);

        $this->parser->parse($xml);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function invalidDocumentProvider(): array
    {
        return [
            'empty' => ['  ', 'The metadata file is empty.'],
            'external entity' => [
                '<?xml version="1.0"?><!DOCTYPE md [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
                . '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="&xxe;"/>',
                'The metadata file must not contain a document type declaration.',
            ],
            'lowercase doctype' => ['<!doctype md><md/>', 'must not contain a document type declaration'],
            'broken XML' => ['<md:EntityDescriptor', 'The metadata file is not a valid XML document.'],
            'other namespace' => ['<EntityDescriptor entityID="x"/>', 'The file is not SAML 2.0 metadata.'],
            'other root' => [
                '<md:IDPSSODescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"/>',
                'The file is not SAML 2.0 metadata.',
            ],
            'no entity ID' => [
                '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID=" "/>',
                'An entity of the metadata file has no entity ID.',
            ],
        ];
    }

    public function testParseRejectsLargeDocument(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('larger than');

        $this->parser->parse(self::IDP . str_repeat(' ', Parser::MAX_SIZE));
    }

    public function testParseRestoresLibxmlErrorHandling(): void
    {
        libxml_use_internal_errors(false);

        try {
            $this->parser->parse('<md:EntityDescriptor');
        } catch (LocalizedException) {
            // The parser rejects the document.
        }

        $this->assertFalse(libxml_use_internal_errors());
    }
}

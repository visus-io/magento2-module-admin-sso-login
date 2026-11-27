<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Metadata\Parser;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\AttributeAliases;
use Visus\AdminSsoLogin\Service\Provider\AttributePresets;
use Visus\AdminSsoLogin\Service\Provider\MetadataImporter;

class MetadataImporterTest extends TestCase
{
    private const string EXPIRED_CERTIFICATE = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIDHTCCAgWgAwIBAgIUQuEULQbUHb+tcUOfniU0SFgX3oUwDQYJKoZIhvcNAQEL
BQAwHjEcMBoGA1UEAwwTZXhwaXJlZC5leGFtcGxlLmNvbTAeFw0yMDAxMDEwMDAw
MDBaFw0yMDAyMDEwMDAwMDBaMB4xHDAaBgNVBAMME2V4cGlyZWQuZXhhbXBsZS5j
b20wggEiMA0GCSqGSIb3DQEBAQUAA4IBDwAwggEKAoIBAQC1Qu2WSb4fM/30d2In
g/sQfO6ahP1tLYitjGHrZYi2GrgN4/GoIfL0DmEnc7aRKmHytui7Oq4d1fUduaqn
R8fOKE4nNgVfUDItEmViHNxdgKaX799zuP58ejDXq0Y8DKveZ+0XZiFKMDg02ivg
nFyIFlPOqwW6q8lyfJwjyNLQFa9bAXqUXc8vWnwdHLJhs5e/XsVXIzrkDBWzA3qE
303Qh519Q+XPLTaMrCbUSamTQo/7At/DXQMtokstVgG0hTVUT6WcuSK3jsNR2TWm
kB8X0BGqtCDWRRdCmEjBoNf/9mh8xq4gJNrIvm8UUjUB04j1p+cZJDZVEZYRr72+
jUflAgMBAAGjUzBRMB0GA1UdDgQWBBSgIgi2r3jwZk6qneaO54NU2TGwdzAfBgNV
HSMEGDAWgBSgIgi2r3jwZk6qneaO54NU2TGwdzAPBgNVHRMBAf8EBTADAQH/MA0G
CSqGSIb3DQEBCwUAA4IBAQBBOkvOQe4MibHpM0BpMd27n+7I4LxAHTUwZvMZn7Q2
NiqCnkbPX7uFKtiv6DrmE09Z7ZjxRAeknHuzZUolKfFpGeSE48eRVd7QhqE1z7jD
fkqQVVKtHSzRViiWn1prA8krTkjKWpbH/sepdOYK0jfghHRmb1GTopRxl4kMQKGV
Hqnlj3wRELbwOW7PnfG532sNbOg4tWzN7vcWwt7l0d+bvip0hogjgheq56kUfcj+
9bMDcqNmBVtB9ny0/hcjUfjLcBnvjJ7z79H/afSNsMKc/KBKEUC4ltOz81/oO4vh
ZvuqdfHqKqdth4iAX5b4s1gD8KYtDczzJPnk6TN2QuHi
-----END CERTIFICATE-----
PEM;

    private const string REDIRECT = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect';
    private const string EMAIL = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';
    private const string PERSISTENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';
    private const string TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';

    /**
     * @var ServiceProviderKeyRepositoryInterface&Stub
     */
    private Stub $keyRepository;

    /**
     * @var MetadataImporter
     */
    private MetadataImporter $importer;

    #[\Override]
    protected function setUp(): void
    {
        $this->keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $this->importer = new MetadataImporter(
            new Parser(new XmlLoader()),
            new CertificateFormatter(),
            $this->keyRepository,
            new AttributeAliases(),
            new AttributePresets()
        );
    }

    public function testImportMapsIdentityProviderToFormValues(): void
    {
        $signing = $this->createCertificate('signing.example.com');
        $encryption = $this->createCertificate('encryption.example.com');
        $any = $this->createCertificate('any.example.com');
        $xml = $this->createEntity('https://idp.example.com', [
            $this->createKey($signing, 'signing'),
            $this->createKey($encryption, 'encryption'),
            $this->createKey($any),
            // The importer imports the same certificate in two keys only one time.
            $this->createKey($signing),
        ], [self::PERSISTENT, self::EMAIL]);

        $providers = $this->importer->import($xml);

        $this->assertCount(1, $providers);
        $this->assertSame('https://idp.example.com', $providers[0]['entity_id']);
        $this->assertSame([], $providers[0]['warnings']);

        $values = $providers[0]['values'];
        $this->assertSame('https://idp.example.com', $values['idp_entity_id']);
        $this->assertSame('https://idp.example.com/sso/redirect', $values['idp_sso_url']);
        $this->assertSame($this->normalize($signing) . "\n" . $this->normalize($any), $values['idp_x509_cert']);
        $this->assertStringContainsString('CN=signing.example.com', $values['idp_x509_cert_summary']);
        $this->assertStringContainsString('CN=any.example.com', $values['idp_x509_cert_summary']);
        $this->assertSame(self::EMAIL, $values['name_id_format']);
        $this->assertSame('Example Inc.', $values['name']);
        $this->assertArrayNotHasKey('settings.sign_authn_request', $values);
        $this->assertArrayNotHasKey('settings.attribute_mapping.email', $values);
        $this->assertSame([], $providers[0]['available_attributes']);
    }

    public function testImportProposesMappingFromClaimsOfEntraMetadata(): void
    {
        $claims = '';
        foreach (['name', 'givenname', 'surname', 'emailaddress'] as $claim) {
            $claims .= '<auth:ClaimType Uri="http://schemas.xmlsoap.org/ws/2005/05/identity/claims/' . $claim . '"/>';
        }

        $claims .= '<auth:ClaimType Uri="http://schemas.microsoft.com/ws/2008/06/identity/claims/groups"/>';
        $claims .= '<auth:ClaimType Uri="http://schemas.microsoft.com/claims/authnmethodsreferences"/>';
        $xml = str_replace(
            '<md:IDPSSODescriptor',
            '<md:RoleDescriptor xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xmlns:fed="http://docs.oasis-open.org/wsfed/federation/200706"'
            . ' xmlns:auth="http://docs.oasis-open.org/wsfed/authorization/200706"'
            . ' xsi:type="fed:SecurityTokenServiceType"><fed:ClaimTypesOffered>' . $claims
            . '</fed:ClaimTypesOffered></md:RoleDescriptor><md:IDPSSODescriptor',
            $this->createEntity('https://sts.windows.net/tenant/')
        );

        $provider = $this->importer->import($xml)[0];

        $claimsUri = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/';
        $this->assertSame($claimsUri . 'emailaddress', $provider['values']['settings.attribute_mapping.email']);
        $this->assertSame($claimsUri . 'givenname', $provider['values']['settings.attribute_mapping.firstname']);
        $this->assertSame($claimsUri . 'surname', $provider['values']['settings.attribute_mapping.lastname']);
        $this->assertArrayNotHasKey('settings.attribute_mapping.username', $provider['values']);
        $this->assertSame(
            'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
            $provider['values']['settings.role_mapping.attribute']
        );
        // PhishingResistance reads the authentication methods from fixed claim names, so the import proposes no
        // attribute for them.
        $this->assertArrayNotHasKey('settings.amr_attribute', $provider['values']);
        $this->assertSame([], $provider['warnings']);
        $this->assertCount(6, $provider['available_attributes']);
    }

    public function testImportAppliesPresetOfIdentityProviderWithoutAttributes(): void
    {
        $provider = $this->importer->import($this->createEntity('http://www.okta.com/exk1abc'))[0];

        $this->assertSame('email', $provider['values']['settings.attribute_mapping.email']);
        $this->assertSame('firstName', $provider['values']['settings.attribute_mapping.firstname']);
        $this->assertSame('groups', $provider['values']['settings.role_mapping.attribute']);
        $this->assertArrayNotHasKey('settings.amr_attribute', $provider['values']);
        $this->assertCount(2, $provider['warnings']);
        $this->assertSame(
            'The metadata lists no attributes. The Okta preset filled in the attribute mapping. Compare it with the'
                . ' claims of the IdP.',
            $provider['warnings'][0]
        );
        $this->assertStringContainsString('Okta sends only the attribute statements', $provider['warnings'][1]);
    }

    public function testImportProposesMappingFromIdentityProviderAttributes(): void
    {
        $xml = str_replace(
            '</md:IDPSSODescriptor>',
            '<saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"'
            . ' Name="urn:oid:0.9.2342.19200300.100.1.3" FriendlyName="mail"/>'
            . '<saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="memberOf"/>'
            . '<saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="department"/>'
            . '</md:IDPSSODescriptor>',
            $this->createEntity('https://idp.example.com')
        );

        $provider = $this->importer->import($xml)[0];

        $this->assertSame('urn:oid:0.9.2342.19200300.100.1.3', $provider['values']['settings.attribute_mapping.email']);
        $this->assertSame('memberOf', $provider['values']['settings.role_mapping.attribute']);
        $this->assertArrayNotHasKey('settings.attribute_mapping.firstname', $provider['values']);
        $this->assertSame([
            ['name' => 'urn:oid:0.9.2342.19200300.100.1.3', 'friendly_name' => 'mail'],
            ['name' => 'memberOf', 'friendly_name' => null],
            ['name' => 'department', 'friendly_name' => null],
        ], $provider['available_attributes']);
    }

    /**
     * @return array<string,array{string[],string|null}>
     */
    public static function nameIdFormatProvider(): array
    {
        return [
            'only one known format' => [[self::PERSISTENT, 'urn:custom', self::PERSISTENT], self::PERSISTENT],
            'transient is ignored' => [[self::PERSISTENT, self::TRANSIENT], self::PERSISTENT],
            'X.509 subject name is ignored' => [
                ['urn:oasis:names:tc:SAML:1.1:nameid-format:X509SubjectName', self::PERSISTENT],
                self::PERSISTENT,
            ],
            'only transient keeps the format of the form' => [[self::TRANSIENT], null],
            'unclear choice keeps the format of the form' => [
                [self::PERSISTENT, 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified'],
                null,
            ],
        ];
    }

    /**
     * @param string[] $formats
     * @param string|null $expected The imported format, or null when the import leaves it out
     */
    #[DataProvider('nameIdFormatProvider')]
    public function testImportPicksNameIdFormat(array $formats, ?string $expected): void
    {
        $values = $this->importer->import($this->createEntity('https://idp', null, $formats))[0]['values'];

        if ($expected === null) {
            $this->assertArrayNotHasKey('name_id_format', $values);
        } else {
            $this->assertSame($expected, $values['name_id_format']);
        }
    }

    public function testImportTurnsOnRequestSigningAndWarnsWithoutSigningKey(): void
    {
        $this->keyRepository->method('getSigningList')->willReturn([]);
        $xml = $this->createEntity('https://idp', null, [], ' WantAuthnRequestsSigned="true"');

        $provider = $this->importer->import($xml)[0];

        $this->assertSame('1', $provider['values']['settings.sign_authn_request']);
        $this->assertCount(1, $provider['warnings']);
        $this->assertStringContainsString('service provider key that has not expired', $provider['warnings'][0]);
    }

    public function testImportDoesNotWarnWithSigningKey(): void
    {
        $this->keyRepository->method('getSigningList')
            ->willReturn([$this->createStub(ServiceProviderKeyInterface::class)]);
        $xml = $this->createEntity('https://idp', null, [], ' WantAuthnRequestsSigned="true"');

        $this->assertSame([], $this->importer->import($xml)[0]['warnings']);
    }

    public function testImportWarnsAboutExpiredCertificate(): void
    {
        $xml = $this->createEntity('https://idp', [$this->createKey(self::EXPIRED_CERTIFICATE, 'signing')]);

        $warnings = $this->importer->import($xml)[0]['warnings'];

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('expired on 2020-02-01', $warnings[0]);
    }

    public function testImportReportsProviderWithoutRedirectBinding(): void
    {
        $xml = $this->createEntity('https://idp', null, [], '', 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST');

        $this->assertSame(
            [
                'entity_id' => 'https://idp',
                'error' => 'The IdP has no single sign-on URL with the HTTP-Redirect binding.',
            ],
            $this->importer->import($xml)[0]
        );
    }

    public function testImportReportsProviderWithOnlyEncryptionCertificate(): void
    {
        $xml = $this->createEntity('https://idp', [$this->createKey($this->createCertificate('e'), 'encryption')]);

        $this->assertSame('The IdP has no signing certificate.', $this->importer->import($xml)[0]['error']);
    }

    public function testImportReportsEcCertificate(): void
    {
        $xml = $this->createEntity('https://idp', [
            $this->createKey($this->createCertificate('rsa'), 'signing'),
            $this->createKey($this->createCertificate('ec', true), 'signing'),
        ]);

        $this->assertSame(
            'IdP signing certificate 2 is not an RSA certificate. The module does not support ECDSA.',
            $this->importer->import($xml)[0]['error']
        );
    }

    public function testImportReportsCertificateThatDoesNotParse(): void
    {
        $xml = $this->createEntity('https://idp', ['<md:KeyDescriptor><ds:KeyInfo><ds:X509Data>'
            . '<ds:X509Certificate>QUJD</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor>']);

        $this->assertSame(
            'IdP signing certificate 1 is not a valid X.509 certificate.',
            $this->importer->import($xml)[0]['error']
        );
    }

    public function testImportListsEachIdentityProviderOfAggregate(): void
    {
        $xml = '<md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"'
            . ' xmlns:ds="http://www.w3.org/2000/09/xmldsig#">'
            . $this->createEntity('https://one', null, [], '', self::REDIRECT, false)
            // A service provider has no identity provider role.
            . '<md:EntityDescriptor entityID="https://sp"><md:SPSSODescriptor'
            . ' protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/></md:EntityDescriptor>'
            . $this->createEntity('https://two', null, [], '', self::REDIRECT, false)
            . '</md:EntitiesDescriptor>';

        $this->assertSame(
            ['https://one', 'https://two'],
            array_column($this->importer->import($xml), 'entity_id')
        );
    }

    public function testImportRejectsFileWithoutSaml2IdentityProvider(): void
    {
        $xml = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://idp">'
            . '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:1.1:protocol"/>'
            . '</md:EntityDescriptor>';

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The metadata file does not describe a SAML 2.0 identity provider.');

        $this->importer->import($xml);
    }

    /**
     * Create the metadata of an identity provider.
     *
     * @param string $entityId
     * @param string[]|null $keys The KeyDescriptor elements, or null for one signing key
     * @param string[] $nameIdFormats
     * @param string $idpAttributes
     * @param string $binding
     * @param bool $isRoot
     */
    private function createEntity(
        string $entityId,
        ?array $keys = null,
        array $nameIdFormats = [],
        string $idpAttributes = '',
        string $binding = self::REDIRECT,
        bool $isRoot = true
    ): string {
        $keys ??= [$this->createKey($this->createCertificate('idp.example.com'), 'signing')];
        $namespaces = $isRoot
            ? ' xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" xmlns:ds="http://www.w3.org/2000/09/xmldsig#"'
            : '';
        $formats = implode('', array_map(
            static fn (string $format): string => "<md:NameIDFormat>$format</md:NameIDFormat>",
            $nameIdFormats
        ));

        return "<md:EntityDescriptor$namespaces entityID=\"$entityId\">"
            . '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"'
            . "$idpAttributes>"
            . implode('', $keys)
            . $formats
            . "<md:SingleSignOnService Binding=\"$binding\" Location=\"$entityId/sso/redirect\"/>"
            . '</md:IDPSSODescriptor>'
            . '<md:Organization><md:OrganizationName xml:lang="en">Example</md:OrganizationName>'
            . '<md:OrganizationDisplayName xml:lang="fr">Exemple</md:OrganizationDisplayName>'
            . '<md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>'
            . '<md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL></md:Organization>'
            . '</md:EntityDescriptor>';
    }

    /**
     * Create a KeyDescriptor element.
     *
     * @param string $pem
     * @param string|null $use
     */
    private function createKey(string $pem, ?string $use = null): string
    {
        $base64 = preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);
        $useAttribute = $use === null ? '' : " use=\"$use\"";

        return "<md:KeyDescriptor$useAttribute><ds:KeyInfo><ds:X509Data>"
            . "<ds:X509Certificate>\n$base64\n</ds:X509Certificate>"
            . '</ds:X509Data></ds:KeyInfo></md:KeyDescriptor>';
    }

    /**
     * Create a self-signed certificate in PEM format.
     *
     * @param string $commonName
     */
    private function createCertificate(string $commonName, bool $ec = false): string
    {
        $key = $ec
            ? openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            : openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => $commonName], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);

        return $certificate;
    }

    /**
     * Get a certificate as the importer writes it: 64-character lines and no final line break.
     *
     * @param string $pem
     */
    private function normalize(string $pem): string
    {
        return trim($pem);
    }
}

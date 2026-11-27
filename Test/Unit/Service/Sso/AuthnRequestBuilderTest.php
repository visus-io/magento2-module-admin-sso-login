<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use DOMDocument;
use DOMXPath;
use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterfaceFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnRequestWriter;
use Visus\AdminSsoLogin\Saml\RedirectBinding;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\RequestSigningKey;
use Visus\AdminSsoLogin\Service\Sso\AuthnRequestBuilder;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Test\Fixture\SamlSigner;

class AuthnRequestBuilderTest extends TestCase
{
    private const string ECDSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256';

    /**
     * @var array<string,mixed>
     */
    private array $saved = [];

    public function testBuildRecordsRequestAndRedirectsWithIt(): void
    {
        $login = $this->createBuilder()->build($this->createProvider([
            'requested_authn_context' => ['urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport'],
            'authn_context_comparison' => 'minimum',
        ], 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'));

        $this->assertMatchesRegularExpression('/^_[0-9a-f]{40}$/', $login->requestId);
        $this->assertSame($login->requestId, $this->saved['request_id']);
        $this->assertSame(7, $this->saved['provider_id']);
        $this->assertNull($this->saved['test_admin_user_id']);
        $this->assertNull($this->saved['reauth_admin_user_id']);
        $this->assertEqualsWithDelta(
            time() + AuthnRequestBuilder::LIFETIME,
            strtotime($this->saved['expires_at'] . ' UTC'),
            5
        );

        $this->assertStringStartsWith('https://idp.test/sso?tenant=1&SAMLRequest=', $login->url);

        $query = $this->getQuery($login->url);
        $this->assertArrayNotHasKey('Signature', $query);

        $xpath = $this->readRequest($query['SAMLRequest']);
        $this->assertSame($login->requestId, $xpath->evaluate('string(/samlp:AuthnRequest/@ID)'));
        $this->assertSame('true', $xpath->evaluate('string(/samlp:AuthnRequest/@ForceAuthn)'));
        $this->assertSame(
            'https://idp.test/sso?tenant=1',
            $xpath->evaluate('string(/samlp:AuthnRequest/@Destination)')
        );
        $this->assertSame(
            'https://admin.test/visus_sso/saml/acs/code/okta',
            $xpath->evaluate('string(/samlp:AuthnRequest/@AssertionConsumerServiceURL)')
        );
        $this->assertSame(
            'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            $xpath->evaluate('string(/samlp:AuthnRequest/@ProtocolBinding)')
        );
        $this->assertSame(
            'https://admin.test/visus_sso/saml/metadata/code/okta',
            $xpath->evaluate('string(/samlp:AuthnRequest/saml:Issuer)')
        );
        $this->assertSame(
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            $xpath->evaluate('string(//samlp:NameIDPolicy/@Format)')
        );
        $this->assertSame('true', $xpath->evaluate('string(//samlp:NameIDPolicy/@AllowCreate)'));
        $this->assertSame('minimum', $xpath->evaluate('string(//samlp:RequestedAuthnContext/@Comparison)'));
        $this->assertSame(
            'urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport',
            $xpath->evaluate('string(//samlp:RequestedAuthnContext/saml:AuthnContextClassRef)')
        );
        $this->assertSame(
            ['Issuer', 'NameIDPolicy', 'RequestedAuthnContext'],
            array_map(static fn ($node): string => $node->localName, iterator_to_array(
                $xpath->query('/samlp:AuthnRequest/*')
            ))
        );
    }

    public function testBuildLeavesOutEmptyOptions(): void
    {
        $xpath = $this->readRequest(
            $this->getQuery($this->createBuilder()->build($this->createProvider([]))->url)['SAMLRequest']
        );

        $this->assertSame(0.0, $xpath->evaluate('count(//samlp:RequestedAuthnContext | //samlp:NameIDPolicy/@Format)'));
    }

    public function testBuildSignsQueryWithOldestSigningKey(): void
    {
        [$privateKey, $certificate] = SamlSigner::createKeyPair();
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getPrivateKey')->willReturn($privateKey);

        $newKey = $this->createMock(ServiceProviderKeyInterface::class);
        $newKey->expects($this->never())->method('getPrivateKey');

        // The list is newest first.
        $login = $this->createBuilder([$newKey, $key])->build($this->createProvider([
            'sign_authn_request' => true,
            'signature_algorithm' => SignatureAlgorithm::RsaSha512->value,
        ]));

        $query = $this->getQuery($login->url);
        $this->assertSame(SignatureAlgorithm::RsaSha512->value, $query['SigAlg']);

        $signed = substr($login->url, (int)strpos($login->url, 'SAMLRequest='));
        $signed = substr($signed, 0, (int)strpos($signed, '&Signature='));
        $this->assertSame(
            1,
            openssl_verify($signed, base64_decode($query['Signature']), $certificate, OPENSSL_ALGO_SHA512)
        );
    }

    public function testBuildSignsWithRsaSha256WhenSavedAlgorithmIsEcdsa(): void
    {
        [$privateKey, $certificate] = SamlSigner::createKeyPair();
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getPrivateKey')->willReturn($privateKey);

        // The module does not support ECDSA. A provider with an ECDSA algorithm uses the default algorithm.
        $login = $this->createBuilder([$key])->build($this->createProvider([
            'sign_authn_request' => true,
            'signature_algorithm' => self::ECDSA_SHA256,
        ]));

        $query = $this->getQuery($login->url);
        $this->assertSame(SignatureAlgorithm::RsaSha256->value, $query['SigAlg']);

        $signed = substr($login->url, (int)strpos($login->url, 'SAMLRequest='));
        $signed = substr($signed, 0, (int)strpos($signed, '&Signature='));
        $this->assertSame(
            1,
            openssl_verify($signed, base64_decode($query['Signature']), $certificate, OPENSSL_ALGO_SHA256)
        );
    }

    public function testBuildIsRefusedWithEcKey(): void
    {
        [$privateKey] = SamlSigner::createKeyPair(true);
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getPrivateKey')->willReturn($privateKey);

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('The service provider key is not an RSA key. The module does not support ECDSA.');

        $this->createBuilder([$key])->build($this->createProvider(['sign_authn_request' => true]));
    }

    public function testBuildIsRefusedWithoutSigningKey(): void
    {
        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('no active service provider key');

        $this->createBuilder([])->build($this->createProvider(['sign_authn_request' => true]));
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unsupportedNameIdFormatProvider(): array
    {
        return [
            'transient' => ['urn:oasis:names:tc:SAML:2.0:nameid-format:transient'],
            'Windows' => ['urn:oasis:names:tc:SAML:1.1:nameid-format:WindowsDomainQualifiedName'],
        ];
    }

    #[DataProvider('unsupportedNameIdFormatProvider')]
    public function testBuildIsRefusedForUnsupportedNameIdFormat(string $nameIdFormat): void
    {
        $this->expectException(LoginException::class);
        $this->expectExceptionMessage($nameIdFormat . ' NameID format. The module does not support this format.');

        try {
            $this->createBuilder()->build($this->createProvider([], $nameIdFormat));
        } finally {
            $this->assertSame([], $this->saved);
        }
    }

    public function testBuildIsRefusedForInactiveProvider(): void
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('isActive')->willReturn(false);
        $provider->method('getIdpSsoUrl')->willReturn('https://idp.test/sso');
        $provider->method('getIdpEntityId')->willReturn('https://idp.test/');

        $this->expectException(LoginException::class);

        $this->createBuilder()->build($provider);
    }

    public function testBuildRecordsTesterAndAcceptsInactiveProviderForTest(): void
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getProviderId')->willReturn(7);
        $provider->method('getCode')->willReturn('okta');
        $provider->method('isActive')->willReturn(false);
        $provider->method('getIdpSsoUrl')->willReturn('https://idp.test/sso');
        $provider->method('getIdpEntityId')->willReturn('https://idp.test/');
        $provider->method('getSettings')->willReturn([]);

        $login = $this->createBuilder()->build($provider, RequestPurpose::Test, 12);

        $this->assertSame($login->requestId, $this->saved['request_id']);
        $this->assertSame(12, $this->saved['test_admin_user_id']);
    }

    public function testBuildRecordsReauthUserForReauth(): void
    {
        $login = $this->createBuilder()->build($this->createProvider([]), RequestPurpose::Reauth, 15);

        $this->assertSame($login->requestId, $this->saved['request_id']);
        $this->assertNull($this->saved['test_admin_user_id']);
        $this->assertSame(15, $this->saved['reauth_admin_user_id']);
    }

    public function testBuildIsRefusedForInactiveProviderForReauth(): void
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('isActive')->willReturn(false);
        $provider->method('getIdpSsoUrl')->willReturn('https://idp.test/sso');
        $provider->method('getIdpEntityId')->willReturn('https://idp.test/');

        $this->expectException(LoginException::class);

        $this->createBuilder()->build($provider, RequestPurpose::Reauth, 15);
    }

    public function testBuildIsRefusedForTestWithoutIdpDetails(): void
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('isActive')->willReturn(true);
        $provider->method('getIdpSsoUrl')->willReturn('');
        $provider->method('getIdpEntityId')->willReturn('https://idp.test/');

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('no IdP entity ID or SSO URL');

        $this->createBuilder()->build($provider, RequestPurpose::Test, 12);
    }

    /**
     * @param string $url
     * @return array<string,string>
     */
    private function getQuery(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * @param string $value The SAMLRequest parameter
     */
    private function readRequest(string $value): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string)gzinflate((string)base64_decode($value, true))));

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('samlp', XmlNamespace::Protocol->value);
        $xpath->registerNamespace('saml', XmlNamespace::Assertion->value);

        return $xpath;
    }

    /**
     * @param array<string,mixed> $settings
     * @param string|null $nameIdFormat
     */
    private function createProvider(array $settings, ?string $nameIdFormat = null): ProviderInterface
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getProviderId')->willReturn(7);
        $provider->method('getCode')->willReturn('okta');
        $provider->method('isActive')->willReturn(true);
        $provider->method('getIdpEntityId')->willReturn('https://idp.test/');
        $provider->method('getIdpSsoUrl')->willReturn('https://idp.test/sso?tenant=1');
        $provider->method('getNameIdFormat')->willReturn($nameIdFormat);
        $provider->method('getSettings')->willReturn($settings);

        return $provider;
    }

    /**
     * @param ServiceProviderKeyInterface[] $keys
     */
    private function createBuilder(array $keys = []): AuthnRequestBuilder
    {
        $request = $this->createStub(AuthnRequestInterface::class);
        $setters = [
            'setRequestId' => 'request_id',
            'setProviderId' => 'provider_id',
            'setExpiresAt' => 'expires_at',
            'setTestAdminUserId' => 'test_admin_user_id',
            'setReauthAdminUserId' => 'reauth_admin_user_id',
        ];
        foreach ($setters as $method => $field) {
            $request->method($method)->willReturnCallback(function (mixed $value) use ($request, $field) {
                $this->saved[$field] = $value;

                return $request;
            });
        }

        $factory = $this->createStub(AuthnRequestInterfaceFactory::class);
        $factory->method('create')->willReturn($request);

        $repository = $this->createMock(AuthnRequestRepositoryInterface::class);
        $repository->expects($this->atMost(1))->method('save')->willReturnArgument(0);

        $keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getSigningList')->willReturn($keys);

        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string
                => 'https://admin.test/' . $route . '/code/' . $params['code']
        );

        return new AuthnRequestBuilder(
            $repository,
            $factory,
            new RequestSigningKey($keyRepository),
            new Endpoints($backendUrl),
            new Settings(),
            new AuthnRequestWriter(),
            new RedirectBinding()
        );
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\AssertionRegistryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Encryption\Decryptor;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseParser;
use Visus\AdminSsoLogin\Saml\Signature\Verifier;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\AssertionDecryptor;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\ResponseValidator;
use Visus\AdminSsoLogin\Test\Fixture\SamlResponseBuilder;
use Visus\AdminSsoLogin\Test\Fixture\SamlSigner;

class ResponseValidatorTest extends TestCase
{
    private const string ACS_URL = 'https://admin.test/visus_sso/saml/acs/code/okta';
    private const string ENTITY_ID = 'https://admin.test/visus_sso/saml/metadata/code/okta';
    private const string PASSWORD_PROTECTED = AuthnContextClass::PasswordProtectedTransport->value;
    private const string X509 = AuthnContextClass::X509->value;

    /**
     * @var array{string,string}|null
     */
    private static ?array $keyPair = null;

    public function testValidateReturnsAssertionAndRecordsIt(): void
    {
        $registry = $this->createMock(AssertionRegistryInterface::class);
        $registry->expects($this->once())
            ->method('register')
            ->with(7, '_assertion1', $this->matchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/'))
            ->willReturn(true);

        $assertion = $this->createValidator($registry)->validate(
            $this->parse($this->createSignedDocument(['assertion_id' => '_assertion1'])),
            $this->createProvider(),
            $this->createRequest()
        );

        $this->assertSame(SamlResponseBuilder::NAME_ID, $assertion->subject?->nameId?->value);
    }

    public function testValidateAcceptsSignedResponseWithUnsignedAssertion(): void
    {
        $document = new SamlResponseBuilder(self::ACS_URL, self::ENTITY_ID)->build();
        SamlSigner::sign($document->documentElement, self::getKeyPair()[0]);

        $assertion = $this->createValidator()->validate(
            $this->parse($document),
            $this->createProvider(['want_assertions_signed' => false]),
            $this->createRequest()
        );

        $this->assertSame(SamlResponseBuilder::NAME_ID, $assertion->subject?->nameId?->value);
    }

    /**
     * @param array<string,mixed> $values Values of the response builder
     * @param callable(DOMDocument):void|null $change Changes the document before the signature
     * @param array<string,mixed> $settings
     * @param string $reason
     */
    #[DataProvider('invalidProvider')]
    public function testValidateRefusesInvalidResponse(
        array $values,
        ?callable $change,
        array $settings,
        string $reason
    ): void {
        $this->expectException(LoginException::class);
        $this->expectExceptionMessage($reason);

        $this->createValidator()->validate(
            $this->parse($this->createSignedDocument($values, $change)),
            $this->createProvider($settings),
            $this->createRequest()
        );
    }

    /**
     * @return array<string,array{array<string,mixed>,callable(DOMDocument):void|null,array<string,mixed>,string}>
     */
    public static function invalidProvider(): array
    {
        $setAttribute = static fn (string $name, string $value): callable
            => static fn (DOMDocument $document) => $document->documentElement->setAttribute($name, $value);
        $assertionChild = static fn (DOMDocument $document, string $name): DOMElement
            => SamlResponseBuilder::getAssertion($document)
                ->getElementsByTagNameNS(XmlNamespace::Assertion->value, $name)->item(0);

        return [
            'other version' => [[], $setAttribute('Version', '1.1'), [], 'not a SAML 2.0 response'],
            'other destination' => [['acs_url' => 'https://evil.test/acs'], null, [], 'another destination'],
            'other request' => [[], $setAttribute('InResponseTo', '_other'), [], 'does not answer the request'],
            'other response issuer' => [
                [],
                static function (DOMDocument $document): void {
                    // The Issuer of the response comes first in the document.
                    $document->getElementsByTagNameNS(XmlNamespace::Assertion->value, 'Issuer')->item(0)
                        ->textContent = 'https://evil.test/';
                },
                [],
                'response comes from another issuer',
            ],
            'failure status' => [
                ['status' => 'urn:oasis:names:tc:SAML:2.0:status:Responder'],
                null,
                [],
                'refused the login (Responder)',
            ],
            'response signature wanted' => [[], null, ['want_response_signed' => true], 'response is not signed'],
            'encryption wanted' => [[], null, ['want_assertions_encrypted' => true], 'assertion is not encrypted'],
            'other assertion issuer' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $assertionChild($document, 'Issuer')->textContent = 'https://evil.test/';
                },
                [],
                'comes from another issuer',
            ],
            'other recipient' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $assertionChild($document, 'SubjectConfirmationData')
                        ->setAttribute('Recipient', 'https://evil.test/acs');
                },
                [],
                'another recipient',
            ],
            'confirmation of other request' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $assertionChild($document, 'SubjectConfirmationData')->setAttribute('InResponseTo', '_other');
                },
                [],
                'confirmation does not answer the request',
            ],
            'confirmation with NotBefore' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $assertionChild($document, 'SubjectConfirmationData')
                        ->setAttribute('NotBefore', '2026-01-01T00:00:00Z');
                },
                [],
                'has a NotBefore time',
            ],
            'other confirmation method' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $assertionChild($document, 'SubjectConfirmation')
                        ->setAttribute('Method', 'urn:oasis:names:tc:SAML:2.0:cm:holder-of-key');
                },
                [],
                'no bearer confirmation',
            ],
            'expired confirmation' => [
                ['now' => new DateTimeImmutable('-1 hour')],
                null,
                [],
                'confirmation has expired',
            ],
            'assertion not valid yet' => [
                ['now' => new DateTimeImmutable('+1 hour')],
                null,
                [],
                'not valid yet',
            ],
            'transient NameID' => [
                ['name_id_format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient'],
                null,
                [],
                'does not support the NameID format',
            ],
            'Kerberos NameID' => [
                ['name_id_format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:kerberos'],
                null,
                [],
                'does not support the NameID format',
            ],
            'other audience' => [['sp_entity_id' => 'https://evil.test/sp'], null, [], 'another audience'],
            'no authentication statement' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $statement = $assertionChild($document, 'AuthnStatement');
                    $statement->parentNode->removeChild($statement);
                },
                [],
                'no authentication statement',
            ],
            'two assertions' => [
                [],
                static function (DOMDocument $document): void {
                    $copy = SamlResponseBuilder::getAssertion($document)->cloneNode(true);
                    $copy->setAttribute('ID', '_second');
                    $document->documentElement->appendChild($copy);
                },
                [],
                'exactly one assertion',
            ],
            'exact context of another class' => [
                ['authn_context_class' => self::X509],
                null,
                ['requested_authn_context' => [self::PASSWORD_PROTECTED], 'authn_context_comparison' => 'exact'],
                'authentication context ' . self::X509 . ', which does not satisfy the request',
            ],
            'minimum context of an unsupported class' => [
                [],
                null,
                ['requested_authn_context' => [self::PASSWORD_PROTECTED], 'authn_context_comparison' => 'minimum'],
                'does not satisfy the request',
            ],
            'better context of the requested class' => [
                ['authn_context_class' => self::PASSWORD_PROTECTED],
                null,
                ['requested_authn_context' => [self::PASSWORD_PROTECTED], 'authn_context_comparison' => 'better'],
                'does not satisfy the request',
            ],
            'no context class' => [
                [],
                static function (DOMDocument $document) use ($assertionChild): void {
                    $classRef = $assertionChild($document, 'AuthnContextClassRef');
                    $classRef->parentNode->removeChild($classRef);
                },
                ['requested_authn_context' => [self::PASSWORD_PROTECTED]],
                'no authentication context class',
            ],
        ];
    }

    /**
     * @param string $classRef
     * @param array<string,mixed> $settings
     */
    #[DataProvider('satisfiedContextProvider')]
    public function testValidateAcceptsContextThatSatisfiesRequest(string $classRef, array $settings): void
    {
        $assertion = $this->createValidator()->validate(
            $this->parse($this->createSignedDocument(['authn_context_class' => $classRef])),
            $this->createProvider($settings),
            $this->createRequest()
        );

        $this->assertSame($classRef, $assertion->authnStatements[0]->authnContext->classRef);
    }

    /**
     * @return array<string,array{string,array<string,mixed>}>
     */
    public static function satisfiedContextProvider(): array
    {
        return [
            'no request' => [AuthnContextClass::Password->value, []],
            'exact class' => [
                self::X509,
                [
                    'requested_authn_context' => [self::PASSWORD_PROTECTED, self::X509],
                    'authn_context_comparison' => 'exact',
                ],
            ],
            'minimum with another supported class' => [
                self::X509,
                ['requested_authn_context' => [self::PASSWORD_PROTECTED], 'authn_context_comparison' => 'minimum'],
            ],
            'better with another supported class' => [
                self::X509,
                ['requested_authn_context' => [self::PASSWORD_PROTECTED], 'authn_context_comparison' => 'better'],
            ],
        ];
    }

    public function testValidateRefusesUnsignedAssertionOfUnsignedResponse(): void
    {
        $document = new SamlResponseBuilder(self::ACS_URL, self::ENTITY_ID)->build();

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('The assertion is not signed.');

        $this->createValidator()->validate(
            $this->parse($document),
            $this->createProvider(['want_assertions_signed' => false]),
            $this->createRequest()
        );
    }

    public function testValidateRefusesAssertionChangedAfterSignature(): void
    {
        $document = $this->createSignedDocument();
        $nameId = SamlResponseBuilder::getAssertion($document)
            ->getElementsByTagNameNS(XmlNamespace::Assertion->value, 'NameID')->item(0);
        $nameId->textContent = 'eve@example.com';

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('The signature of the assertion is not valid');

        $this->createValidator()->validate($this->parse($document), $this->createProvider(), $this->createRequest());
    }

    public function testValidateRefusesUsedAssertion(): void
    {
        $registry = $this->createStub(AssertionRegistryInterface::class);
        $registry->method('register')->willReturn(false);

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('accepted this assertion before');

        $this->createValidator($registry)->validate(
            $this->parse($this->createSignedDocument()),
            $this->createProvider(),
            $this->createRequest()
        );
    }

    /**
     * @return array{string,string}
     */
    private static function getKeyPair(): array
    {
        return self::$keyPair ??= SamlSigner::createKeyPair();
    }

    /**
     * Build a response, change it, then sign its assertion.
     *
     * @param array<string,mixed> $values
     * @param callable(DOMDocument):void|null $change
     */
    private function createSignedDocument(array $values = [], ?callable $change = null): DOMDocument
    {
        $document = new SamlResponseBuilder(self::ACS_URL, self::ENTITY_ID, $values)->build();
        if ($change !== null) {
            $change($document);
        }

        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), self::getKeyPair()[0]);

        return $document;
    }

    /**
     * @param DOMDocument $document
     */
    private function parse(DOMDocument $document): ParsedResponse
    {
        return new ResponseParser(new XmlLoader())->parse((string)$document->saveXML());
    }

    /**
     * @param array<string,mixed> $settings
     */
    private function createProvider(array $settings = []): ProviderInterface
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getProviderId')->willReturn(7);
        $provider->method('getCode')->willReturn('okta');
        $provider->method('getIdpEntityId')->willReturn(SamlResponseBuilder::IDP_ENTITY_ID);
        $provider->method('getIdpX509Cert')->willReturn(self::getKeyPair()[1]);
        $provider->method('getSettings')->willReturn($settings);

        return $provider;
    }

    /**
     * @return AuthnRequestInterface
     */
    private function createRequest(): AuthnRequestInterface
    {
        $request = $this->createStub(AuthnRequestInterface::class);
        $request->method('getRequestId')->willReturn(SamlResponseBuilder::REQUEST_ID);

        return $request;
    }

    /**
     * @param AssertionRegistryInterface|null $registry
     */
    private function createValidator(?AssertionRegistryInterface $registry = null): ResponseValidator
    {
        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string
                => 'https://admin.test/' . $route . '/code/' . $params['code']
        );
        if ($registry === null) {
            $registry = $this->createStub(AssertionRegistryInterface::class);
            $registry->method('register')->willReturn(true);
        }

        return new ResponseValidator(
            new Verifier(new Settings(), new CertificateFormatter()),
            new Endpoints($backendUrl),
            new Settings(),
            $registry,
            new AssertionDecryptor(
                $this->createStub(ServiceProviderKeyRepositoryInterface::class),
                new Decryptor(new XmlLoader()),
                new ResponseParser(new XmlLoader())
            )
        );
    }
}

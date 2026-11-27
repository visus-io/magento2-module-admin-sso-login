<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContext;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnStatement;
use Visus\AdminSsoLogin\Service\Sso\PhishingResistance;

class PhishingResistanceTest extends TestCase
{
    private const string ENTRA_METHOD = 'http://schemas.microsoft.com/ws/2008/06/identity/authenticationmethod/';
    private const string MULTIPLE_AUTHN = 'http://schemas.microsoft.com/claims/multipleauthn';
    private const string ADFS_METHOD = 'https://schemas.microsoft.com/ws/2008/06/identity/authenticationmethod/';
    private const string CLASSES = 'urn:oasis:names:tc:SAML:2.0:ac:classes:';
    private const string ENTRA_CLAIM = 'http://schemas.microsoft.com/claims/authnmethodsreferences';
    private const string ADFS_CLAIM = 'http://schemas.microsoft.com/ws/2008/06/identity/claims/authenticationmethod';
    private const string PASSWORD = self::CLASSES . 'PasswordProtectedTransport';

    /**
     * @param string[] $amrValues
     * @param array<int,string|null> $classRefs The context class of each authentication statement
     * @param bool $expected
     */
    #[DataProvider('authenticationProvider')]
    public function testIsPhishingResistant(array $amrValues, array $classRefs, bool $expected): void
    {
        $attributes = $amrValues === [] ? [] : [new Attribute('amr', null, null, $amrValues)];

        $this->assertSame(
            $expected,
            new PhishingResistance()->isPhishingResistant($attributes, $this->createStatements($classRefs))
        );
    }

    /**
     * @param Attribute[] $attributes
     * @param bool $expected
     */
    #[DataProvider('attributeProvider')]
    public function testIsPhishingResistantReadsOnlyAmrClaims(array $attributes, bool $expected): void
    {
        $this->assertSame(
            $expected,
            new PhishingResistance()->isPhishingResistant($attributes, $this->createStatements([self::PASSWORD]))
        );
    }

    /**
     * @return array<string,array{Attribute[],bool}>
     */
    public static function attributeProvider(): array
    {
        return [
            'entra claim' => [[new Attribute(self::ENTRA_CLAIM, null, null, [self::ENTRA_METHOD . 'fido'])], true],
            'adfs claim' => [
                [new Attribute(self::ADFS_CLAIM, null, null, [self::ADFS_METHOD . 'tlsclient', self::MULTIPLE_AUTHN])],
                true,
            ],
            'group named like a method' => [[new Attribute('groups', null, null, ['sc', 'fido'])], false],
            'friendly name amr on another attribute' => [[new Attribute('department', null, 'amr', ['hwk'])], false],
            'name differs in case' => [[new Attribute('AMR', null, null, ['phr'])], false],
            'uri of an unknown namespace' => [[new Attribute('amr', null, null, ['https://idp.example/fido'])], false],
            'urn of an unknown namespace' => [[new Attribute('amr', null, null, ['urn:example:passkey'])], false],
            'microsoft uri outside the namespaces' => [
                [new Attribute('amr', null, null, ['https://schemas.microsoft.com/other/fido'])],
                false,
            ],
            'unknown uri next to a weak method' => [
                [new Attribute('amr', null, null, ['pwd,https://idp.example/hwk'])],
                false,
            ],
        ];
    }

    public function testConfiguredAttributeNamesAddToDefaults(): void
    {
        $phishingResistance = new PhishingResistance(['urn:example:amr']);
        $statements = $this->createStatements([self::PASSWORD]);

        $configured = new Attribute('urn:example:amr', null, null, ['phr']);

        $this->assertTrue($phishingResistance->isPhishingResistant([$configured], $statements));
        $this->assertTrue(
            $phishingResistance->isPhishingResistant([new Attribute('amr', null, null, ['phr'])], $statements)
        );
    }

    public function testGetAmrValuesAndAttributeName(): void
    {
        $attributes = [
            new Attribute('groups', null, null, ['sc']),
            new Attribute('amr', null, null, ['pwd', ' ']),
            new Attribute(self::ENTRA_CLAIM, null, null, [' fido ', 'pwd']),
        ];
        $phishingResistance = new PhishingResistance();

        $this->assertSame(['pwd', 'fido'], $phishingResistance->getAmrValues($attributes));
        $this->assertSame(self::ENTRA_CLAIM, $phishingResistance->getAmrAttributeName($attributes));
        $this->assertNull($phishingResistance->getAmrAttributeName([new Attribute('groups', null, null, ['sc'])]));
        $this->assertSame([], $phishingResistance->getAmrValues([]));
    }

    /**
     * @return array<string,array{string[],array<int,string|null>,bool}>
     */
    public static function authenticationProvider(): array
    {
        $password = [self::PASSWORD];

        return [
            'entra passkey' => [[self::ENTRA_METHOD . 'fido', self::MULTIPLE_AUTHN], $password, true],
            'entra windows hello' => [[self::ENTRA_METHOD . 'hwk', self::MULTIPLE_AUTHN], $password, true],
            'entra password and push' => [
                [self::ENTRA_METHOD . 'password', self::ENTRA_METHOD . 'rsa', self::MULTIPLE_AUTHN],
                $password,
                false,
            ],
            'entra phone sign-in' => [[self::ENTRA_METHOD . 'swk', self::MULTIPLE_AUTHN], $password, false],
            'entra device certificate' => [[self::ENTRA_METHOD . 'x509'], $password, false],
            'entra multifactor certificate' => [[self::ENTRA_METHOD . 'x509', self::MULTIPLE_AUTHN], $password, true],
            'adfs tls client certificate' => [[self::ADFS_METHOD . 'tlsclient', self::MULTIPLE_AUTHN], $password, true],
            'adfs tls client certificate alone' => [[self::ADFS_METHOD . 'tlsclient'], $password, false],
            'okta fastpass' => [['phr'], $password, true],
            'okta security key' => [['pop', 'mfa'], $password, true],
            'okta verify push' => [['pwd', 'mfa', 'swk'], $password, false],
            'okta comma-separated push' => [['swk,pwd,mfa'], $password, false],
            'okta comma-separated security key' => [['pwd, POP ,mfa'], $password, true],
            'okta smart card' => [['sc', 'hwk'], $password, true],
            'auth0 security key' => [['pwd', 'webauthn-roaming'], $password, true],
            'auth0 passkey' => [['passkey'], $password, true],
            'auth0 one-time password' => [['pwd', 'otp'], $password, false],
            'mfa alone' => [['mfa'], $password, false],
            'unknown method' => [['magic'], $password, false],
            'no amr' => [[], $password, false],
            'no amr nor statement' => [[], [], false],
            'smartcard pki context' => [[], [self::CLASSES . 'SmartcardPKI'], true],
            'smartcard pki context and weak amr' => [['pwd'], [self::CLASSES . 'SmartcardPKI'], true],
            // Without the granular AMR claim, Entra ID sends password and multipleauthn for a passkey sign-in too.
            'entra passkey without granular amr' => [
                [self::ENTRA_METHOD . 'password', self::MULTIPLE_AUTHN],
                [self::CLASSES . 'SmartcardPKI'],
                true,
            ],
            'entra password and mfa without granular amr' => [
                [self::ENTRA_METHOD . 'password', self::MULTIPLE_AUTHN],
                [self::CLASSES . 'MobileTwoFactorContract'],
                false,
            ],
            'smartcard pki and password contexts' => [
                [],
                [self::CLASSES . 'SmartcardPKI', self::CLASSES . 'Password'],
                false,
            ],
            'software pki context' => [[], [self::CLASSES . 'SoftwarePKI'], false],
            'no context class' => [[], [null], false],
        ];
    }

    /**
     * @param array<int,string|null> $classRefs
     * @return AuthnStatement[]
     */
    private function createStatements(array $classRefs): array
    {
        return array_map(
            static fn (?string $classRef): AuthnStatement => new AuthnStatement(
                new DateTimeImmutable(),
                new AuthnContext($classRef)
            ),
            $classRefs
        );
    }
}

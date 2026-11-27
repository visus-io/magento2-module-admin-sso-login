<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Provider\Settings;

class SettingsTest extends TestCase
{
    private const string RSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    private const string RSA_SHA512 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512';
    private const string SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const string SHA512 = 'http://www.w3.org/2001/04/xmlenc#sha512';
    private const string PASSWORD_PROTECTED = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport';
    private const string X509 = 'urn:oasis:names:tc:SAML:2.0:ac:classes:X509';

    /**
     * @var Settings
     */
    private Settings $settings;

    #[\Override]
    protected function setUp(): void
    {
        $this->settings = new Settings();
    }

    public function testDefaultsRequireSignedAssertionsAndStrongAlgorithms(): void
    {
        $this->assertSame([
            'attribute_mapping' => ['email' => null, 'firstname' => null, 'lastname' => null],
            'custom_attributes' => [],
            'role_mapping' => ['attribute' => null, 'rules' => [], 'sync_on_login' => false, 'deny_unmatched' => false],
            'sign_authn_request' => false,
            'want_assertions_signed' => true,
            'want_response_signed' => false,
            'want_assertions_encrypted' => false,
            'signature_algorithm' => self::RSA_SHA256,
            'digest_algorithm' => self::SHA256,
            'requested_authn_context' => [],
            'authn_context_comparison' => 'exact',
        ], $this->settings->getDefaults());
    }

    public function testNormalizeKeepsValidSettings(): void
    {
        $result = $this->settings->normalize([
            'attribute_mapping' => ['email' => ' mail ', 'firstname' => 'givenName'],
            'sign_authn_request' => true,
            'want_assertions_signed' => false,
            'signature_algorithm' => self::RSA_SHA512,
            'digest_algorithm' => self::SHA512,
            'requested_authn_context' => [self::PASSWORD_PROTECTED, self::X509],
            'authn_context_comparison' => 'minimum',
            'amr_attribute' => ' amr ',
        ]);

        $this->assertSame(
            ['email' => 'mail', 'firstname' => 'givenName', 'lastname' => null],
            $result['attribute_mapping']
        );
        $this->assertTrue($result['sign_authn_request']);
        $this->assertFalse($result['want_assertions_signed']);
        $this->assertSame(self::RSA_SHA512, $result['signature_algorithm']);
        $this->assertSame(self::SHA512, $result['digest_algorithm']);
        $this->assertSame([self::PASSWORD_PROTECTED, self::X509], $result['requested_authn_context']);
        $this->assertSame('minimum', $result['authn_context_comparison']);
        // The setting of the AMR attribute no longer exists, so normalize() removes a stored value.
        $this->assertArrayNotHasKey('amr_attribute', $result);
    }

    public function testNormalizeReadsFlagsOfFormPost(): void
    {
        $result = $this->settings->normalize([
            'sign_authn_request' => '1',
            'want_assertions_signed' => '0',
            'want_response_signed' => 'garbage',
        ]);

        $this->assertTrue($result['sign_authn_request']);
        $this->assertFalse($result['want_assertions_signed']);
        $this->assertFalse($result['want_response_signed']);
    }

    public function testNormalizeDropsRemovedForceAuthnSetting(): void
    {
        $this->assertArrayNotHasKey('force_authn', $this->settings->normalize(['force_authn' => true]));
    }

    public function testNormalizeKeepsDefaultOfFlagThatIsNotScalar(): void
    {
        $result = $this->settings->normalize(['want_assertions_signed' => ['1']]);

        $this->assertTrue($result['want_assertions_signed']);
    }

    public function testNormalizeReplacesUnknownValuesWithDefaults(): void
    {
        $result = $this->settings->normalize([
            'attribute_mapping' => 'mail',
            'signature_algorithm' => 'none',
            'digest_algorithm' => 42,
            'requested_authn_context' => ['unknown', self::X509, self::X509, ['nested']],
            'authn_context_comparison' => 'sometimes',
        ]);

        $this->assertSame(
            ['email' => null, 'firstname' => null, 'lastname' => null],
            $result['attribute_mapping']
        );
        $this->assertSame(self::RSA_SHA256, $result['signature_algorithm']);
        $this->assertSame(self::SHA256, $result['digest_algorithm']);
        $this->assertSame([self::X509], $result['requested_authn_context']);
        $this->assertSame('exact', $result['authn_context_comparison']);
    }

    public function testNormalizeDropsUnsupportedAuthnContext(): void
    {
        $result = $this->settings->normalize([
            'requested_authn_context' => ['urn:oasis:names:tc:SAML:2.0:ac:classes:Password', self::X509],
            'authn_context_comparison' => 'maximum',
        ]);

        $this->assertSame([self::X509], $result['requested_authn_context']);
        $this->assertSame('exact', $result['authn_context_comparison']);
    }

    public function testNormalizeReplacesSha1WithDefaults(): void
    {
        $result = $this->settings->normalize([
            'signature_algorithm' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            'digest_algorithm' => 'http://www.w3.org/2000/09/xmldsig#sha1',
        ]);

        $this->assertSame(self::RSA_SHA256, $result['signature_algorithm']);
        $this->assertSame(self::SHA256, $result['digest_algorithm']);
    }

    public function testAllowedAlgorithmsExcludeSha1(): void
    {
        $signature = array_column($this->settings->getSignatureAlgorithms(), 'value');
        $digest = array_column($this->settings->getDigestAlgorithms(), 'value');

        $this->assertNotContains('http://www.w3.org/2000/09/xmldsig#rsa-sha1', $signature);
        $this->assertContains(self::RSA_SHA512, $signature);
        $this->assertNotContains('http://www.w3.org/2000/09/xmldsig#sha1', $digest);
        $this->assertContains(self::SHA512, $digest);
        $this->assertFalse($this->settings->isSignatureAlgorithmAllowed(['array']));
    }

    public function testNormalizeDropsUnknownKeys(): void
    {
        $result = $this->settings->normalize(['legacy_option' => true, 'attribute_mapping' => ['phone' => 'tel']]);

        $this->assertArrayNotHasKey('legacy_option', $result);
        $this->assertArrayNotHasKey('phone', $result['attribute_mapping']);
    }

    public function testNormalizeDropsStoredUsernameMapping(): void
    {
        $result = $this->settings->normalize(['attribute_mapping' => ['email' => 'mail', 'username' => 'uid']]);

        $this->assertArrayNotHasKey('username', $result['attribute_mapping']);
        $this->assertSame('mail', $result['attribute_mapping']['email']);
    }

    public function testNormalizeMapsAdditionalUserFields(): void
    {
        $settings = new Settings(
            ['interface_locale' => 'Interface Locale', 'email' => 'Ignored', 'username' => 'Reserved']
        );

        $result = $settings->normalize(['attribute_mapping' => ['interface_locale' => ' locale ', 'phone' => 'tel']]);

        $this->assertSame(['interface_locale' => 'Interface Locale'], $settings->getAdditionalUserFields());
        $this->assertSame(
            ['email', 'firstname', 'lastname', 'interface_locale'],
            $settings->getUserFields()
        );
        $this->assertSame('locale', $result['attribute_mapping']['interface_locale']);
        $this->assertArrayNotHasKey('phone', $result['attribute_mapping']);
    }

    public function testNormalizeKeepsValidCustomAttributes(): void
    {
        $result = $this->settings->normalize(['custom_attributes' => [
            ['code' => ' department ', 'attribute' => ' dept '],
            ['code' => 'department', 'attribute' => 'duplicate'],
            ['code' => 'Bad Code', 'attribute' => 'x'],
            ['code' => 'no_attribute', 'attribute' => ''],
            ['code' => '', 'attribute' => ''],
            'not a row',
            ['code' => 'employee_id', 'attribute' => 'employeeNumber'],
        ]]);

        $this->assertSame([
            ['code' => 'department', 'attribute' => 'dept'],
            ['code' => 'employee_id', 'attribute' => 'employeeNumber'],
        ], $result['custom_attributes']);
    }

    public function testNormalizeKeepsRoleRulesInPositionOrder(): void
    {
        $result = $this->settings->normalize(['role_mapping' => [
            'attribute' => ' groups ',
            'rules' => [
                ['value' => 'editors', 'role_id' => '3', 'position' => '2'],
                ['value' => 'admins', 'role_id' => 1, 'position' => '1'],
                ['value' => 'no-role', 'role_id' => ''],
                ['value' => '', 'role_id' => 2],
                ['value' => 'bad-role', 'role_id' => 'x'],
            ],
            'sync_on_login' => '1',
            'deny_unmatched' => 'true',
        ]]);

        $this->assertSame([
            'attribute' => 'groups',
            'rules' => [['value' => 'admins', 'role_id' => 1], ['value' => 'editors', 'role_id' => 3]],
            'sync_on_login' => true,
            'deny_unmatched' => true,
        ], $result['role_mapping']);
    }

    public function testUserFieldRowsReplaceTheAdditionalFieldsOfTheMapping(): void
    {
        $settings = new Settings(['interface_locale' => 'Interface Locale']);

        $result = $settings->normalize([
            'attribute_mapping' => ['email' => 'mail', 'interface_locale' => 'stale'],
            'additional_user_fields' => [
                ['field' => 'interface_locale', 'attribute' => 'locale'],
                ['field' => 'email', 'attribute' => 'ignored'],
            ],
        ]);

        $this->assertSame('mail', $result['attribute_mapping']['email']);
        $this->assertSame('locale', $result['attribute_mapping']['interface_locale']);
        $this->assertArrayNotHasKey('additional_user_fields', $result);
        $this->assertSame(
            [['field' => 'interface_locale', 'attribute' => 'locale']],
            $settings->toFormRows($result)
        );
    }

    public function testNoUserFieldRowsClearTheAdditionalFields(): void
    {
        $settings = new Settings(['interface_locale' => 'Interface Locale']);

        $result = $settings->normalize([
            'attribute_mapping' => ['interface_locale' => 'stale'],
            'additional_user_fields' => [],
        ]);

        $this->assertNull($result['attribute_mapping']['interface_locale']);
    }

    public function testStoredMappingWithoutRowsKeepsTheAdditionalFields(): void
    {
        $settings = new Settings(['interface_locale' => 'Interface Locale']);

        $result = $settings->normalize(['attribute_mapping' => ['interface_locale' => 'locale']]);

        $this->assertSame('locale', $result['attribute_mapping']['interface_locale']);
    }
}

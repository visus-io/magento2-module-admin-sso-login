<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Model\Source\AdminRole;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Provider\Validator;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\RequestSigningKey;
use Visus\AdminSsoLogin\Test\Fixture\SamlSigner;

class ValidatorTest extends TestCase
{
    private const string PERSISTENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';

    /**
     * @var string|null A certificate that the tests share, because a key takes time to generate
     */
    private static ?string $certificate = null;

    /**
     * @var Validator
     */
    private Validator $validator;

    /**
     * @var ServiceProviderKeyInterface[] The keys that the key repository reports as active
     */
    private array $activeKeys;

    /**
     * @var ServiceProviderKeyInterface[] The keys that the key repository reports as able to sign
     */
    private array $signingKeys;

    #[\Override]
    protected function setUp(): void
    {
        $this->activeKeys = [$this->createStub(ServiceProviderKeyInterface::class)];
        $this->signingKeys = $this->activeKeys;
        /** @var ServiceProviderKeyRepositoryInterface&MockObject $keyRepository */
        $keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getActiveList')->willReturnCallback(fn (): array => $this->activeKeys);
        $keyRepository->method('getSigningList')->willReturnCallback(fn (): array => $this->signingKeys);

        $adminRoles = $this->createStub(AdminRole::class);
        $adminRoles->method('toOptionArray')->willReturn([['value' => 1, 'label' => 'Administrators']]);

        $this->validator = new Validator(
            new CertificateFormatter(),
            new Settings(['interface_locale' => 'Interface Locale']),
            $keyRepository,
            $adminRoles,
            new RequestSigningKey($keyRepository)
        );
    }

    /**
     * @return array<string,array{array<string,mixed>}>
     */
    public static function validProvider(): array
    {
        return [
            'defaults' => [[]],
            'bundle of valid certificates' => [
                ['idp_x509_cert' => self::getCertificate() . "\n" . self::getCertificate()],
            ],
            'draft without IdP details' => [
                ['is_active' => false, 'idp_entity_id' => null, 'idp_sso_url' => null, 'idp_x509_cert' => null],
            ],
            'draft with part of the IdP details' => [
                ['is_active' => false, 'idp_sso_url' => '', 'idp_x509_cert' => ''],
            ],
            'empty optional values' => [[
                'name_id_format' => '',
                'settings' => ['signature_algorithm' => '', 'requested_authn_context' => ''],
            ]],
            'custom attributes and role rules' => [[
                'settings' => [
                    'custom_attributes' => [
                        ['code' => 'department', 'attribute' => 'dept'],
                        ['code' => '', 'attribute' => ' '],
                    ],
                    'role_mapping' => [
                        'attribute' => 'groups',
                        'rules' => [['value' => 'admins', 'role_id' => '1'], ['value' => '', 'role_id' => '']],
                        'deny_unmatched' => '1',
                    ],
                ],
            ]],
            'additional user field' => [[
                'settings' => ['additional_user_fields' => [
                    ['field' => 'interface_locale', 'attribute' => 'locale'],
                    ['field' => '', 'attribute' => ''],
                ]],
            ]],
            'persistent NameID with email attribute' => [[
                'name_id_format' => self::PERSISTENT,
                'settings' => ['attribute_mapping' => ['email' => 'mail']],
            ]],
            'inactive provider with persistent NameID without email attribute' => [[
                'is_active' => false,
                'name_id_format' => self::PERSISTENT,
            ]],
            'unspecified NameID without email attribute' => [[
                'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified',
            ]],
            'provisioning role from rules that deny the others' => [[
                'default_role_id' => null,
                'settings' => ['role_mapping' => [
                    'attribute' => 'groups',
                    'rules' => [['value' => 'admins', 'role_id' => '1']],
                    'deny_unmatched' => '1',
                ]],
            ]],
            'role sync with rules' => [[
                'settings' => ['role_mapping' => [
                    'attribute' => 'groups',
                    'rules' => [['value' => 'admins', 'role_id' => '1']],
                    'sync_on_login' => '1',
                ]],
            ]],
            'signed response alone' => [[
                'settings' => ['want_assertions_signed' => false, 'want_response_signed' => true],
            ]],
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    #[DataProvider('validProvider')]
    public function testValidProviderHasNoErrors(array $data): void
    {
        $this->assertSame([], $this->validate($data));
    }

    /**
     * @return array<string,array{array<string,mixed>,string}>
     */
    public static function invalidProvider(): array
    {
        return [
            'code with uppercase' => [['code' => 'Okta'], 'The provider code must have'],
            'code too long' => [['code' => str_repeat('a', 65)], 'The provider code must have'],
            'empty name' => [['name' => '  '], 'The provider name must have'],
            'active without entity ID' => [['idp_entity_id' => ''], 'The IdP entity ID must have'],
            'active without certificate' => [['idp_x509_cert' => null], 'Enter at least one'],
            'draft with too long entity ID' => [
                ['is_active' => false, 'idp_entity_id' => str_repeat('a', 1025)],
                'The IdP entity ID must have',
            ],
            'draft with HTTP SSO URL' => [
                ['is_active' => false, 'idp_sso_url' => 'http://idp.example.com/sso'],
                'single sign-on URL must be',
            ],
            'draft with broken certificate' => [
                ['is_active' => false, 'idp_x509_cert' => 'not a certificate'],
                'Enter at least one',
            ],
            'HTTP SSO URL' => [['idp_sso_url' => 'http://idp.example.com/sso'], 'single sign-on URL must be'],
            'relative SSO URL' => [['idp_sso_url' => '/sso'], 'single sign-on URL must be'],
            'no certificate' => [['idp_x509_cert' => 'not a certificate'], 'Enter at least one'],
            'broken certificate' => [
                ['idp_x509_cert' => "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----"],
                'IdP signing certificate 1 is not a valid',
            ],
            'unknown NameID format' => [['name_id_format' => 'urn:nope'], 'NameID format is unknown'],
            'transient NameID format' => [
                ['name_id_format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient'],
                'NameID format. Use the email address',
            ],
            'entity NameID format' => [
                ['name_id_format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:entity'],
                'NameID format. Use the email address',
            ],
            'auto-provision without role' => [
                ['auto_provision' => true, 'default_role_id' => null],
                'Select the role',
            ],
            'unknown signature algorithm' => [
                ['settings' => ['signature_algorithm' => 'none']],
                'The module does not support the signature algorithm.',
            ],
            'RSA-SHA1 signature algorithm' => [
                ['settings' => ['signature_algorithm' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1']],
                'The module does not support the signature algorithm. Do not use SHA-1 or ECDSA algorithms.',
            ],
            'unknown digest algorithm' => [
                ['settings' => ['digest_algorithm' => 'md5']],
                'The module does not support the digest algorithm.',
            ],
            'SHA-1 digest algorithm' => [
                ['settings' => ['digest_algorithm' => 'http://www.w3.org/2000/09/xmldsig#sha1']],
                'The module does not support the digest algorithm. Do not use SHA-1 algorithms.',
            ],
            'unknown comparison' => [
                ['settings' => ['authn_context_comparison' => 'sometimes']],
                'The authentication context comparison is unknown.',
            ],
            'unknown authn context class' => [
                ['settings' => ['requested_authn_context' => ['urn:nope']]],
                'unknown class',
            ],
            'maximum comparison' => [
                ['settings' => ['authn_context_comparison' => 'maximum']],
                'The module does not support the "maximum" authentication context comparison.',
            ],
            'unsupported authn context class' => [
                ['settings' => ['requested_authn_context' => ['urn:oasis:names:tc:SAML:2.0:ac:classes:Password']]],
                'The module does not support the "urn:oasis:names:tc:SAML:2.0:ac:classes:Password" authentication'
                    . ' context class.',
            ],
            'role that is not an admin role' => [['default_role_id' => 7], 'is not an admin user role'],
            'persistent NameID without email attribute' => [
                ['name_id_format' => self::PERSISTENT],
                'Enter the email attribute, or use the email address NameID format',
            ],
            'auto-provision without role and rules that do not deny' => [
                ['default_role_id' => null, 'settings' => ['role_mapping' => [
                    'attribute' => 'groups',
                    'rules' => [['value' => 'admins', 'role_id' => '1']],
                ]]],
                'Select the role',
            ],
            'user field row without field' => [
                ['settings' => ['additional_user_fields' => [['field' => '', 'attribute' => 'locale']]]],
                'Select the admin user field that the "locale" attribute fills.',
            ],
            'user field row with unknown field' => [
                ['settings' => ['additional_user_fields' => [['field' => 'email', 'attribute' => 'mail']]]],
                'An IdP attribute cannot fill the "email" admin user field.',
            ],
            'user field row without attribute' => [
                ['settings' => ['additional_user_fields' => [['field' => 'interface_locale', 'attribute' => '']]]],
                'Enter the IdP attribute that fills the "Interface Locale" admin user field.',
            ],
            'duplicate user field rows' => [
                ['settings' => ['additional_user_fields' => [
                    ['field' => 'interface_locale', 'attribute' => 'locale'],
                    ['field' => 'interface_locale', 'attribute' => 'lang'],
                ]]],
                'The "Interface Locale" admin user field has more than one row.',
            ],
            'duplicate role rule group' => [
                ['settings' => ['role_mapping' => ['attribute' => 'groups', 'rules' => [
                    ['value' => 'admins', 'role_id' => 1],
                    ['value' => 'admins', 'role_id' => 1],
                ]]]],
                'The "admins" group has more than one role rule.',
            ],
            'role sync without rules' => [
                ['settings' => ['role_mapping' => ['attribute' => 'groups', 'sync_on_login' => true]]],
                'To update the role at each login, add at least one rule.',
            ],
            'custom attribute without code' => [
                ['settings' => ['custom_attributes' => [['code' => '', 'attribute' => 'dept']]]],
                'Enter a code for the custom attribute that reads "dept".',
            ],
            'custom attribute with invalid code' => [
                ['settings' => ['custom_attributes' => [['code' => 'Dept', 'attribute' => 'dept']]]],
                'The "Dept" custom attribute code must start with a lowercase letter',
            ],
            'custom attribute without attribute' => [
                ['settings' => ['custom_attributes' => [['code' => 'dept', 'attribute' => '']]]],
                'Enter the IdP attribute of the "dept" custom attribute.',
            ],
            'duplicate custom attribute code' => [
                ['settings' => ['custom_attributes' => [
                    ['code' => 'dept', 'attribute' => 'a'],
                    ['code' => 'dept', 'attribute' => 'b'],
                ]]],
                'Two or more custom attributes use the "dept" code.',
            ],
            'role rule without value' => [
                ['settings' => ['role_mapping' => ['attribute' => 'groups', 'rules' => [['role_id' => 1]]]]],
                'Enter the group value of each role rule.',
            ],
            'role rule without role' => [
                ['settings' => ['role_mapping' => ['attribute' => 'groups', 'rules' => [['value' => 'admins']]]]],
                'Select the role of the "admins" group.',
            ],
            'role rule with user role' => [
                ['settings' => ['role_mapping' => [
                    'attribute' => 'groups',
                    'rules' => [['value' => 'admins', 'role_id' => 7]],
                ]]],
                'The role with the "7" ID is not an admin user role.',
            ],
            'role rules without attribute' => [
                ['settings' => ['role_mapping' => ['rules' => [['value' => 'admins', 'role_id' => 1]]]]],
                'Enter the attribute that lists the groups',
            ],
            'deny unmatched without rules' => [
                ['settings' => ['role_mapping' => ['attribute' => 'groups', 'deny_unmatched' => true]]],
                'add at least one rule',
            ],
            'no signature required' => [
                ['settings' => ['want_assertions_signed' => false, 'want_response_signed' => false]],
                'Require a signed response, a signed assertion, or both.',
            ],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @param string $message
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidProviderHasError(array $data, string $message): void
    {
        $errors = $this->validate($data);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString($message, (string)$errors[0]);
    }

    public function testActiveProviderNeedsIdpDetails(): void
    {
        $errors = $this->validate(['idp_entity_id' => null, 'idp_sso_url' => '', 'idp_x509_cert' => null]);

        $this->assertSame([
            'To activate the provider, enter the IdP details, or import the IdP metadata. '
            . 'You can save an inactive provider without them.',
        ], array_map('strval', $errors));
    }

    public function testActiveProviderNeedsAnActiveKeyToSignOrDecrypt(): void
    {
        $this->activeKeys = [];
        $this->signingKeys = [];

        $errors = $this->validate([
            'settings' => ['sign_authn_request' => true, 'want_assertions_encrypted' => true],
        ]);

        $this->assertSame([
            'To sign authentication requests, activate or generate a service provider key that has not expired.',
            'To decrypt assertions, activate or generate a service provider key first.',
        ], array_map('strval', $errors));
    }

    public function testExpiredKeyDecryptsButDoesNotSign(): void
    {
        $this->signingKeys = [];

        $this->assertSame([], $this->validate(['settings' => ['want_assertions_encrypted' => true]]));

        $errors = $this->validate(['settings' => ['sign_authn_request' => true]]);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('a service provider key that has not expired', (string)$errors[0]);
    }

    public function testEcSigningKeyIsReported(): void
    {
        $this->signingKeys = [$this->createKey(true)];

        $errors = array_map('strval', $this->validate(['settings' => ['sign_authn_request' => true]]));

        $this->assertSame([
            'The service provider key that signs requests is not an RSA key. The module does not support ECDSA. '
            . 'Generate a new key and deactivate the old key.',
        ], $errors);
    }

    public function testEcdsaSignatureAlgorithmIsRejected(): void
    {
        $errors = array_map('strval', $this->validate([
            'settings' => ['signature_algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256'],
        ]));

        $this->assertSame(
            ['The module does not support the signature algorithm. Do not use SHA-1 or ECDSA algorithms.'],
            $errors
        );
    }

    public function testEcIdpCertificateIsRejected(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = openssl_csr_new(['commonName' => 'idp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);

        $errors = array_map('strval', $this->validate(['idp_x509_cert' => self::getCertificate() . $certificate]));

        $this->assertSame(
            ['IdP signing certificate 2 is not an RSA certificate. The module does not support ECDSA.'],
            $errors
        );
    }

    public function testOldestSigningKeyDecidesTheAlgorithm(): void
    {
        // The list is newest first. The new EC key does not sign yet.
        $this->signingKeys = [$this->createKey(true), $this->createKey(false)];

        $this->assertSame([], $this->validate(['settings' => ['sign_authn_request' => true]]));
    }

    public function testInactiveProviderMayLackTheKey(): void
    {
        $this->activeKeys = [];
        $this->signingKeys = [];

        $this->assertSame([], $this->validate([
            'is_active' => false,
            'settings' => ['sign_authn_request' => true, 'want_assertions_encrypted' => true],
        ]));
    }

    public function testValidatorListsEachProblem(): void
    {
        $this->assertCount(3, $this->validate(['code' => '', 'name' => '', 'idp_sso_url' => '/sso']));
    }

    /**
     * Create a service provider key with a certificate.
     *
     * @param bool $ec
     */
    private function createKey(bool $ec): ServiceProviderKeyInterface
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getX509Cert')->willReturn(SamlSigner::createKeyPair($ec)[1]);

        return $key;
    }

    /**
     * Validate a provider that differs from a valid provider by the given values.
     *
     * @param array<string,mixed> $data
     * @return array<int,mixed>
     */
    private function validate(array $data): array
    {
        $data += [
            'code' => 'okta',
            'name' => 'Okta',
            'is_active' => true,
            'idp_entity_id' => 'http://www.okta.com/exk1',
            'idp_sso_url' => 'https://example.okta.com/app/sso/saml',
            'idp_x509_cert' => self::getCertificate(),
            'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            'auto_provision' => true,
            'default_role_id' => 1,
            'settings' => ['signature_algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'],
        ];

        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getCode')->willReturn($data['code']);
        $provider->method('getName')->willReturn($data['name']);
        $provider->method('isActive')->willReturn($data['is_active']);
        $provider->method('getIdpEntityId')->willReturn($data['idp_entity_id']);
        $provider->method('getIdpSsoUrl')->willReturn($data['idp_sso_url']);
        $provider->method('getIdpX509Cert')->willReturn($data['idp_x509_cert']);
        $provider->method('getNameIdFormat')->willReturn($data['name_id_format']);
        $provider->method('isAutoProvision')->willReturn($data['auto_provision']);
        $provider->method('getDefaultRoleId')->willReturn($data['default_role_id']);
        $provider->method('getSettings')->willReturn($data['settings']);

        return $this->validator->validate($provider);
    }

    /**
     * Get a self-signed certificate.
     *
     * @return string The certificate in PEM format
     */
    private static function getCertificate(): string
    {
        if (self::$certificate === null) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            $request = openssl_csr_new(['commonName' => 'idp.example.com'], $key, ['digest_alg' => 'sha256']);
            $certificate = openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']);
            openssl_x509_export($certificate, self::$certificate);
        }

        return self::$certificate;
    }
}

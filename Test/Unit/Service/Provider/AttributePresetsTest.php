<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Provider\AttributePresets;

class AttributePresetsTest extends TestCase
{
    /**
     * @return array<string,array{string,string|null}>
     */
    public static function entityIdProvider(): array
    {
        return [
            'Entra ID' => ['https://sts.windows.net/112b98ea-c020-4576-bc3d-5dffdf21dc21/', 'entra'],
            'AD FS' => ['http://adfs.example.com/adfs/services/trust', 'adfs'],
            'Okta' => ['http://www.okta.com/exk1abc', 'okta'],
            'Google' => ['https://accounts.google.com/o/saml2?idpid=C0385vj7y', 'google'],
            'AWS IAM Identity Center' => [
                'https://portal.sso.eu-central-1.amazonaws.com/saml/assertion/b2yJrC4kjy3ZAS0a2SeDJj74eb',
                'aws',
            ],
            'Keycloak' => ['https://sso.example.com/realms/staff', 'keycloak'],
            'legacy Keycloak' => ['https://sso.example.com/auth/realms/staff/', 'keycloak'],
            'Auth0 tenant domain' => ['urn:dev-abc123.us.auth0.com', 'auth0'],
            'Auth0 URN' => ['urn:auth0:example', 'auth0'],
            'PingOne' => ['https://auth.pingone.com/0a7af83d-4ed9-4510-93cd-506fe835f69a', 'pingone'],
            'PingOne EU' => ['https://auth.pingone.eu/0a7af83d-4ed9-4510-93cd-506fe835f69a/', 'pingone'],
            'PingOne SSO endpoint' => [
                'https://auth.pingone.com/0a7af83d-4ed9-4510-93cd-506fe835f69a/saml20/idp/sso',
                null,
            ],
            'unknown' => ['https://idp.example.com/saml', null],
        ];
    }

    #[DataProvider('entityIdProvider')]
    public function testDetectFindsPresetFromEntityId(string $entityId, ?string $expected): void
    {
        $this->assertSame($expected, new AttributePresets()->detect($entityId));
    }

    public function testConfiguredPresetsAddToAndReplaceDefaults(): void
    {
        $presets = new AttributePresets([
            'okta' => ['label' => 'Okta (custom)', 'mapping' => ['email' => 'mail', 'firstname' => '']],
            'onelogin' => [
                'label' => 'OneLogin',
                'mapping' => ['email' => 'Email'],
                'entity_id_patterns' => ['#onelogin\.com#'],
            ],
            'broken' => 'not a preset',
        ])->getAll();

        $this->assertSame(
            ['entra', 'adfs', 'okta', 'google', 'aws', 'keycloak', 'auth0', 'pingone', 'eduperson', 'onelogin'],
            array_keys($presets)
        );
        $this->assertSame(
            [
                'label' => 'Okta (custom)',
                'mapping' => ['email' => 'mail'],
                'groups' => null,
                'note' => null,
                'entity_id_patterns' => [],
            ],
            $presets['okta']
        );
        $this->assertSame('urn:oid:2.5.4.42', $presets['eduperson']['mapping']['firstname']);
        $this->assertArrayNotHasKey('username', $presets['eduperson']['mapping']);
        $this->assertSame('urn:oid:1.2.840.113549.1.9.1', $presets['keycloak']['mapping']['email']);
        $this->assertSame('Role', $presets['keycloak']['groups']);
        $this->assertStringContainsString('${user:groups}', $presets['aws']['note']);
    }
}

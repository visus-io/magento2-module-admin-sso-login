<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Service\Provider\AttributeResolver;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;
use Visus\AdminSsoLogin\Service\Provider\Settings;

class AttributeResolverTest extends TestCase
{
    private const array SETTINGS = [
        'attribute_mapping' => ['email' => 'mail', 'firstname' => 'givenName', 'interface_locale' => 'locale'],
        'custom_attributes' => [
            ['code' => 'department', 'attribute' => 'dept'],
            ['code' => 'missing', 'attribute' => 'absent'],
        ],
        'role_mapping' => [
            'attribute' => 'groups',
            'rules' => [['value' => 'admins', 'role_id' => 1], ['value' => 'editors', 'role_id' => 3]],
        ],
    ];

    public function testResolveMapsFieldsCustomAttributesAndFirstMatchingRole(): void
    {
        $result = $this->resolve(self::SETTINGS, [
            new Attribute('urn:oid:0.9.2342.19200300.100.1.3', null, 'mail', ['jane@example.com', 'other@example.com']),
            new Attribute('givenName', null, null, [' ', 'Jane']),
            new Attribute('locale', null, null, ['fr_FR']),
            new Attribute('dept', null, null, ['Sales', 'Sales', 'Ops']),
            new Attribute('groups', null, null, ['editors', 'admins']),
        ]);

        $this->assertSame(
            ['email' => 'jane@example.com', 'firstname' => 'Jane', 'interface_locale' => 'fr_FR'],
            $result->userFields
        );
        $this->assertSame(['department' => ['Sales', 'Ops']], $result->customAttributes);
        $this->assertSame(1, $result->roleId);
        $this->assertTrue($result->isRoleMatched);
        $this->assertFalse($result->isDenied);
        $this->assertFalse($result->isRoleSynced);
    }

    public function testResolveFallsBackToDefaultRole(): void
    {
        $result = $this->resolve(self::SETTINGS, [new Attribute('groups', null, null, ['Admins'])]);

        $this->assertSame(5, $result->roleId);
        $this->assertFalse($result->isRoleMatched);
        $this->assertFalse($result->isDenied);
        $this->assertSame([], $result->userFields);
    }

    public function testResolveDeniesUnmatchedUserWhenConfigured(): void
    {
        $settings = self::SETTINGS;
        $settings['role_mapping'] += ['deny_unmatched' => true, 'sync_on_login' => true];

        $result = $this->resolve($settings, []);

        $this->assertTrue($result->isDenied);
        $this->assertTrue($result->isRoleSynced);
    }

    /**
     * @param array<string,mixed> $settings
     * @param Attribute[] $attributes
     */
    private function resolve(array $settings, array $attributes): ResolvedAttributes
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getSettings')->willReturn($settings);
        $provider->method('getDefaultRoleId')->willReturn(5);

        return (new AttributeResolver(new Settings(['interface_locale' => 'Interface Locale'])))
            ->resolve($provider, $attributes);
    }
}

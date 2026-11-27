<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Service\Provider\AttributeAliases;

class AttributeAliasesTest extends TestCase
{
    private const string CLAIMS = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/';

    public function testMatchProposesEntraClaims(): void
    {
        $matches = new AttributeAliases()->match([
            new Attribute(self::CLAIMS . 'name'),
            new Attribute(self::CLAIMS . 'emailaddress'),
            new Attribute(self::CLAIMS . 'givenname'),
            new Attribute(self::CLAIMS . 'surname'),
            new Attribute('http://schemas.microsoft.com/ws/2008/06/identity/claims/groups'),
            new Attribute('http://schemas.microsoft.com/claims/authnmethodsreferences'),
        ]);

        $this->assertSame([
            'email' => self::CLAIMS . 'emailaddress',
            'firstname' => self::CLAIMS . 'givenname',
            'lastname' => self::CLAIMS . 'surname',
            'groups' => 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
        ], $matches);
    }

    public function testMatchUsesFriendlyNameAndIgnoresCase(): void
    {
        $matches = new AttributeAliases()->match([
            new Attribute('urn:oid:9.9', null, 'GivenName'),
            new Attribute('UID'),
        ]);

        // The username of an SSO user is its email address, so no attribute fills it.
        $this->assertSame(['firstname' => 'urn:oid:9.9'], $matches);
    }

    public function testMatchFallsBackToUserPrincipalNameAndUsesEachAttributeOnce(): void
    {
        $matches = new AttributeAliases()->match([new Attribute(self::CLAIMS . 'name')]);

        $this->assertSame(['email' => self::CLAIMS . 'name'], $matches);
    }

    public function testMatchProposesKeycloakAndAuth0Names(): void
    {
        $matches = new AttributeAliases()->match([
            new Attribute('urn:oid:1.2.840.113549.1.9.1', null, 'email'),
            new Attribute('http://schemas.xmlsoap.org/claims/Group'),
        ]);

        $this->assertSame(
            ['email' => 'urn:oid:1.2.840.113549.1.9.1', 'groups' => 'http://schemas.xmlsoap.org/claims/Group'],
            $matches
        );
    }

    public function testConfiguredNamesComeFirst(): void
    {
        $aliases = new AttributeAliases(['email' => ['corpMail'], 'interface_locale' => ['locale']]);

        $matches = $aliases->match([new Attribute('mail'), new Attribute('corpMail'), new Attribute('locale')]);

        $this->assertSame(['email' => 'corpMail', 'interface_locale' => 'locale'], $matches);
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Visus\AdminSsoLogin\Saml\Assertion\Attribute;

/**
 * Well-known names of the IdP attributes that fill the admin user fields and list the groups.
 *
 * The metadata import uses them to propose a mapping from the attributes that the IdP says it supplies. The names
 * cover the LDAP, X500 and eduPerson OIDs, their short names, and the claim URIs of Microsoft Entra ID, AD FS and
 * Auth0.
 */
readonly class AttributeAliases
{
    /**
     * The key of the group attribute among the targets.
     */
    public const string GROUPS = 'groups';

    private const string CLAIMS = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/';

    /**
     * The names of each target, from the most to the least specific.
     */
    private const array DEFAULTS = [
        'email' => [
            'urn:oid:0.9.2342.19200300.100.1.3',
            // The X500 email mapper of Keycloak.
            'urn:oid:1.2.840.113549.1.9.1',
            self::CLAIMS . 'emailaddress',
            'mail',
            'email',
            'emailaddress',
            // The user principal name of Entra ID, which is often the email address.
            self::CLAIMS . 'name',
        ],
        'firstname' => ['urn:oid:2.5.4.42', self::CLAIMS . 'givenname', 'givenName', 'firstName'],
        'lastname' => ['urn:oid:2.5.4.4', self::CLAIMS . 'surname', 'sn', 'surname', 'lastName'],
        self::GROUPS => [
            'urn:oid:1.3.6.1.4.1.5923.1.5.1.1',
            'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
            'http://schemas.microsoft.com/ws/2008/06/identity/claims/role',
            // The Group claim type of AD FS and Auth0.
            'http://schemas.xmlsoap.org/claims/Group',
            'groups',
            'memberOf',
            'role',
        ],
    ];

    /**
     * @param array<string,string[]> $aliases More names for each target, which come before the default names. Another
     *     module can add them through di.xml.
     */
    public function __construct(
        private array $aliases = []
    ) {
    }

    /**
     * Propose an attribute for each target.
     *
     * A name matches the name or the friendly name of an attribute. The comparison ignores case. The proposal is the
     * name of the attribute, because the assertion possibly does not have the friendly name. An attribute fills one
     * target at most.
     *
     * @param Attribute[] $attributes The attributes that the IdP says it supplies
     * @return array<string,string> The attribute name of each target that has a match: the user fields and GROUPS
     */
    public function match(array $attributes): array
    {
        $matches = [];
        foreach ($this->getAliases() as $target => $names) {
            foreach ($names as $name) {
                $attribute = $this->find($attributes, $name, $matches);
                if ($attribute !== null) {
                    $matches[$target] = $attribute->name;
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * Get the names of each target: the configured names, then the default ones.
     *
     * @return array<string,string[]>
     */
    private function getAliases(): array
    {
        $aliases = self::DEFAULTS;
        foreach ($this->aliases as $target => $names) {
            if (is_string($target) && is_array($names)) {
                $aliases[$target] = array_values(array_unique([
                    ...array_filter($names, 'is_string'),
                    ...($aliases[$target] ?? []),
                ]));
            }
        }

        return $aliases;
    }

    /**
     * Find the attribute that a name matches, among the attributes that no target uses yet.
     *
     * @param Attribute[] $attributes
     * @param string $name
     * @param array<string,string> $matches The attribute names that targets already use
     */
    private function find(array $attributes, string $name, array $matches): ?Attribute
    {
        foreach ($attributes as $attribute) {
            if (in_array($attribute->name, $matches, true)) {
                continue;
            }

            if (strcasecmp($attribute->name, $name) === 0
                || ($attribute->friendlyName !== null && strcasecmp($attribute->friendlyName, $name) === 0)
            ) {
                return $attribute;
            }
        }

        return null;
    }
}

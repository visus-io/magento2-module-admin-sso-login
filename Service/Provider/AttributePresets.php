<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

/**
 * The usual attribute names of well-known identity providers.
 *
 * A preset fills in the attribute mapping and the group attribute of the provider form. The metadata import applies
 * the preset of the IdP when the metadata lists no attributes. The IdP can send other names, so the admin must examine
 * them. The authentication methods have no preset: PhishingResistance reads them from fixed claim names.
 */
readonly class AttributePresets
{
    public const string LABEL = 'label';
    public const string MAPPING = 'mapping';
    public const string GROUPS = 'groups';
    public const string NOTE = 'note';
    public const string ENTITY_ID_PATTERNS = 'entity_id_patterns';

    private const string CLAIMS = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/';

    /**
     * The presets of the IdPs. Each preset agrees with the documentation of its vendor.
     *
     * Entra ID, Auth0 and Keycloak send their names by default. AD FS sends the claims that its claim rules issue, with
     * these claim types. Okta, Google, AWS IAM Identity Center and PingOne send the attributes that the admin defines.
     * Their presets use the common names, so the admin must give the attributes these names.
     */
    private const array DEFAULTS = [
        'entra' => [
            self::LABEL => 'Microsoft Entra ID',
            self::MAPPING => [
                'email' => self::CLAIMS . 'emailaddress',
                'firstname' => self::CLAIMS . 'givenname',
                'lastname' => self::CLAIMS . 'surname',
            ],
            self::GROUPS => 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
            self::NOTE => 'Entra ID sends the groups claim only after you add a group claim to the app, and sends the'
                . ' object IDs of the groups by default: use them as group values. To skip the two-factor'
                . ' authentication of Magento after a passkey, security key or Windows Hello for Business sign-in,'
                . ' edit the Manifest of the app registration, and add {"name": "amr", "additionalProperties":'
                . ' ["include_granular_amr"]} to optionalClaims.saml2Token. Without it, Entra ID sends only'
                . ' password and multipleauthn, which do not tell whether the method was phishing-resistant.',
            self::ENTITY_ID_PATTERNS => ['#^https://sts\.windows\.net/#'],
        ],
        'adfs' => [
            self::LABEL => 'AD FS',
            self::MAPPING => [
                'email' => self::CLAIMS . 'emailaddress',
                'firstname' => self::CLAIMS . 'givenname',
                'lastname' => self::CLAIMS . 'surname',
            ],
            self::GROUPS => 'http://schemas.xmlsoap.org/claims/Group',
            self::NOTE => 'AD FS sends only the claims that the claim rules of the relying party trust issue, such as'
                . ' a Send LDAP Attributes as Claims rule. To skip the two-factor authentication of Magento after a'
                . ' certificate and multifactor sign-in, add a rule that passes the authentication method claims'
                . ' through.',
            self::ENTITY_ID_PATTERNS => ['#/adfs/services/trust/?$#i'],
        ],
        'okta' => [
            self::LABEL => 'Okta',
            self::MAPPING => ['email' => 'email', 'firstname' => 'firstName', 'lastname' => 'lastName'],
            self::GROUPS => 'groups',
            self::NOTE => 'Okta sends only the attribute statements of the app. Add the email, firstName and lastName'
                . ' attribute statements, and a groups group attribute statement. To skip the two-factor'
                . ' authentication of Magento after an Okta FastPass or security key sign-in, add an amr attribute'
                . ' statement with the value session.amr.',
            self::ENTITY_ID_PATTERNS => ['#^https?://www\.okta\.com/#'],
        ],
        'google' => [
            self::LABEL => 'Google Workspace / Cloud Identity',
            self::MAPPING => ['email' => 'email', 'firstname' => 'firstName', 'lastname' => 'lastName'],
            self::GROUPS => 'groups',
            self::NOTE => 'Google sends only the attributes that the attribute mapping of the SAML app defines. Map'
                . ' Primary email, First name and Last name to email, firstName and lastName, and the groups to'
                . ' groups. Google sends the names of the groups. Google does not send how the user authenticated,'
                . ' so the two-factor authentication of Magento always applies.',
            self::ENTITY_ID_PATTERNS => ['#^https://accounts\.google\.com/o/saml2\?idpid=#'],
        ],
        'aws' => [
            self::LABEL => 'AWS IAM Identity Center',
            self::MAPPING => ['email' => 'email', 'firstname' => 'firstName', 'lastname' => 'lastName'],
            self::GROUPS => 'groups',
            self::NOTE => 'IAM Identity Center sends only the attribute mappings of the app. Map email to'
                . ' ${user:email}, firstName to ${user:givenName}, lastName to ${user:familyName}, and groups to'
                . ' ${user:groups}, which sends the IDs of the groups. IAM Identity Center does not send how the'
                . ' user authenticated, so the two-factor authentication of Magento always applies.',
            self::ENTITY_ID_PATTERNS => ['#^https://portal\.sso\.[a-z0-9-]+\.amazonaws\.com/saml/assertion/#'],
        ],
        'keycloak' => [
            self::LABEL => 'Keycloak',
            self::MAPPING => [
                'email' => 'urn:oid:1.2.840.113549.1.9.1',
                'firstname' => 'urn:oid:2.5.4.42',
                'lastname' => 'urn:oid:2.5.4.4',
            ],
            self::GROUPS => 'Role',
            self::NOTE => 'Add the X500 email, X500 givenName and X500 surname mappers to the client. The default'
                . ' role list mapper sends the roles in the Role attribute. To map groups instead, add a Group list'
                . ' mapper, which sends the full group paths in the member attribute. Keycloak does not send the'
                . ' authentication methods over SAML, so the two-factor authentication of Magento applies, unless'
                . ' step-up authentication maps the level of a WebAuthn sign-in to the SmartcardPKI context class.',
            self::ENTITY_ID_PATTERNS => ['#/realms/[^/]+/?$#'],
        ],
        'auth0' => [
            self::LABEL => 'Auth0',
            self::MAPPING => [
                'email' => self::CLAIMS . 'emailaddress',
                'firstname' => self::CLAIMS . 'givenname',
                'lastname' => self::CLAIMS . 'surname',
            ],
            self::GROUPS => 'http://schemas.xmlsoap.org/claims/Group',
            self::NOTE => 'The SAML2 Web App addon sends these claims by default. It sends groups only when the'
                . ' user profile has groups. To skip the two-factor authentication of Magento after a passkey or'
                . ' security key sign-in, add a post-login Action that calls api.samlResponse.setAttribute(\'amr\','
                . ' event.authentication.methods.map(m => m.type ?? m.name)).',
            self::ENTITY_ID_PATTERNS => ['#^urn:(auth0:|[a-z0-9.-]+\.auth0\.com$)#i'],
        ],
        'pingone' => [
            self::LABEL => 'PingOne / PingID',
            self::MAPPING => ['email' => 'email', 'firstname' => 'firstName', 'lastname' => 'lastName'],
            self::GROUPS => 'groups',
            self::NOTE => 'PingOne sends only the attribute mappings of the SAML app. Map email, firstName and'
                . ' lastName to Email Address, Given Name and Family Name, and groups to Group Names, which sends'
                . ' the names of the groups. PingOne does not send how the user authenticated, so the two-factor'
                . ' authentication of Magento always applies, even after a PingID sign-in.',
            self::ENTITY_ID_PATTERNS => ['#^https://auth\.pingone\.(com|eu|ca|asia|com\.au|sg)/[0-9a-f-]{36}/?$#i'],
        ],
        'eduperson' => [
            self::LABEL => 'Shibboleth / eduPerson (OIDs)',
            self::MAPPING => [
                'email' => 'urn:oid:0.9.2342.19200300.100.1.3',
                'firstname' => 'urn:oid:2.5.4.42',
                'lastname' => 'urn:oid:2.5.4.4',
            ],
            self::GROUPS => 'urn:oid:1.3.6.1.4.1.5923.1.5.1.1',
            self::NOTE => 'The IdP must release mail, givenName, sn and isMemberOf to the service provider.',
            self::ENTITY_ID_PATTERNS => [],
        ],
    ];

    /**
     * @param array<string,array<string,mixed>> $presets More presets, or replacements of the default ones, by code.
     *     Another module can add them through di.xml.
     */
    public function __construct(
        private array $presets = []
    ) {
    }

    /**
     * Get the presets by code.
     *
     * @return array<string,array<string,mixed>> Each preset has a label, a mapping, a group attribute or null, a
     *     note or null, and the entity ID patterns
     */
    public function getAll(): array
    {
        $presets = [];
        foreach (array_replace(self::DEFAULTS, $this->presets) as $code => $preset) {
            if (!is_string($code) || !is_array($preset)) {
                continue;
            }

            $mapping = is_array($preset[self::MAPPING] ?? null) ? $preset[self::MAPPING] : [];
            $patterns = is_array($preset[self::ENTITY_ID_PATTERNS] ?? null) ? $preset[self::ENTITY_ID_PATTERNS] : [];
            $groups = $preset[self::GROUPS] ?? null;
            $presets[$code] = [
                self::LABEL => (string)($preset[self::LABEL] ?? $code),
                self::MAPPING => array_filter(
                    $mapping,
                    static fn (mixed $name): bool => is_string($name) && $name !== ''
                ),
                self::GROUPS => is_string($groups) && $groups !== '' ? $groups : null,
                self::NOTE => is_scalar($preset[self::NOTE] ?? null) ? (string)$preset[self::NOTE] : null,
                self::ENTITY_ID_PATTERNS => array_values(array_filter($patterns, 'is_string')),
            ];
        }

        return $presets;
    }

    /**
     * Get the code of the preset of an IdP, from its entity ID.
     *
     * @param string $entityId
     * @return string|null Null when no preset matches
     */
    public function detect(string $entityId): ?string
    {
        return array_find_key(
            $this->getAll(),
            fn (array $preset): bool => array_any(
                $preset[self::ENTITY_ID_PATTERNS],
                fn (string $pattern): bool => preg_match($pattern, $entityId) === 1
            )
        );
    }
}

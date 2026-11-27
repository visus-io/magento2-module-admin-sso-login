<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnStatement;

/**
 * Tells if the IdP authenticated the user with a phishing-resistant method, so that the SSO login can replace
 * the two-factor authentication of Magento.
 *
 * The authentication method references (AMR) of the assertion decide. They come only from the attributes with a known
 * AMR claim name: the claims of Microsoft Entra ID and AD FS, and amr, which Okta and Auth0 send. Another module can
 * add names through di.xml. The admin cannot choose the attribute, so that a group, a custom attribute or an attribute
 * that the user can edit in the IdP never skips the two-factor authentication. The values are the RFC 8176 values and
 * the vendor values of Okta and Auth0, or URIs of the Microsoft authentication method namespaces, whose last segment
 * is the value. The module ignores a URI of another namespace. When the AMR names no phishing-resistant method, each
 * authentication statement must have the SmartcardPKI context class. Entra ID reports this class for FIDO2 security
 * keys, device-bound passkeys, Windows Hello for Business and multifactor certificate-based authentication. This rule
 * is necessary for an assertion without AMR. It is also necessary for the default authnmethodsreferences claim of
 * Entra ID. Without the granular AMR claim, Entra ID sends only password and multipleauthn, for all methods. Entra ID
 * reports a password or a push in a different context class, and a synced passkey as SoftwarePKI. All other methods
 * are not phishing-resistant.
 */
readonly class PhishingResistance
{
    /**
     * The names of the attributes that list the authentication methods.
     */
    private const array ATTRIBUTE_NAMES = [
        'http://schemas.microsoft.com/claims/authnmethodsreferences',
        // The authentication method claim type of AD FS.
        'http://schemas.microsoft.com/ws/2008/06/identity/claims/authenticationmethod',
        'amr',
    ];

    /**
     * The URIs of the namespaces whose last segment is a method. The scheme can be http or https.
     */
    private const string NAMESPACE_PATTERN
        = '~^https?://schemas\.microsoft\.com/(?:ws/2008/06/identity/authenticationmethod|claims)/([^/#?]+)$~';

    /**
     * The AMR values of a phishing-resistant method.
     *
     * fido: FIDO2 and passkeys of Entra ID. hwk: a hardware-protected key, such as Windows Hello for Business. sc: a
     * smart card. phr: Okta FastPass. pop: WebAuthn of Okta. passkey, webauthn-roaming and webauthn-platform: the
     * WebAuthn methods of Auth0.
     */
    private const array METHODS = [
        'fido',
        'hwk',
        'sc',
        'phr',
        'pop',
        'passkey',
        'webauthn-roaming',
        'webauthn-platform',
    ];

    /**
     * The AMR values of a certificate. A certificate is phishing-resistant only in a multifactor authentication,
     * because alone it can be the certificate of a device.
     */
    private const array CERTIFICATE_METHODS = ['x509', 'tlsclient'];

    /**
     * The AMR values that tell that the user completed a multifactor authentication.
     */
    private const array MFA_METHODS = ['mfa', 'multipleauthn'];

    /**
     * @param string[] $attributeNames More names of AMR attributes, which come before the default names. Another
     *     module can add them through di.xml.
     */
    public function __construct(
        private array $attributeNames = []
    ) {
    }

    /**
     * Tell if an assertion shows a phishing-resistant authentication.
     *
     * @param Attribute[] $attributes The attributes of the attribute statements, decrypted
     * @param AuthnStatement[] $statements The authentication statements of the assertion
     */
    public function isPhishingResistant(array $attributes, array $statements): bool
    {
        $methods = $this->normalize($this->getAmrValues($attributes));
        if (array_intersect($methods, self::METHODS)
            || (array_intersect($methods, self::CERTIFICATE_METHODS) && array_intersect($methods, self::MFA_METHODS))
        ) {
            return true;
        }

        return $statements !== [] && array_all(
            $statements,
            fn (AuthnStatement $statement): bool
                => $statement->authnContext->classRef === AuthnContextClass::SmartcardPki->value
        );
    }

    /**
     * Get the name of the first AMR attribute that the assertion has.
     *
     * @param Attribute[] $attributes
     * @return string|null Null when the assertion has no AMR attribute
     */
    public function getAmrAttributeName(array $attributes): ?string
    {
        $names = $this->getAttributeNames();
        foreach ($names as $name) {
            if (array_any($attributes, static fn (Attribute $attribute): bool => $attribute->name === $name)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Get the values that are not empty of the AMR attributes, as the IdP sent them.
     *
     * A value can list several methods, separated by commas, as Okta can send them.
     *
     * @param Attribute[] $attributes
     * @return string[]
     */
    public function getAmrValues(array $attributes): array
    {
        $names = $this->getAttributeNames();
        $values = [];
        foreach ($attributes as $attribute) {
            if (in_array($attribute->name, $names, true)) {
                array_push($values, ...$attribute->values);
            }
        }

        return array_values(array_unique(array_filter(
            array_map('trim', $values),
            static fn (string $value): bool => $value !== ''
        )));
    }

    /**
     * Get the names of the AMR attributes: the configured names, then the default ones.
     *
     * @return string[]
     */
    private function getAttributeNames(): array
    {
        return array_values(array_unique([
            ...array_filter($this->attributeNames, static fn (mixed $name): bool => is_string($name) && $name !== ''),
            ...self::ATTRIBUTE_NAMES,
        ]));
    }

    /**
     * Get the methods of the AMR values, in lowercase.
     *
     * A URI gives its last segment when its namespace is known, and nothing otherwise.
     *
     * @param string[] $amrValues
     * @return string[]
     */
    private function normalize(array $amrValues): array
    {
        $methods = [];
        foreach ($amrValues as $value) {
            foreach (explode(',', $value) as $method) {
                $method = strtolower(trim($method));
                if (strpbrk($method, '/#:') !== false) {
                    $method = preg_match(self::NAMESPACE_PATTERN, $method, $matches) ? $matches[1] : '';
                }

                if ($method !== '') {
                    $methods[] = $method;
                }
            }
        }

        return $methods;
    }
}

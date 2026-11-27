<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

enum NameIdFormat: string
{
    case Unspecified = 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified';
    case EmailAddress = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';
    case X509SubjectName = 'urn:oasis:names:tc:SAML:1.1:nameid-format:X509SubjectName';
    case WindowsDomainQualifiedName = 'urn:oasis:names:tc:SAML:1.1:nameid-format:WindowsDomainQualifiedName';
    case Kerberos = 'urn:oasis:names:tc:SAML:2.0:nameid-format:kerberos';
    case Entity = 'urn:oasis:names:tc:SAML:2.0:nameid-format:entity';
    case Persistent = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';
    case Transient = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';

    /**
     * Tell if a provider may use the format.
     *
     * The module links an admin user by a stable NameID, or finds the user by email address. The other formats cannot
     * do this. A transient NameID changes at each login. An entity NameID names a SAML entity, not a user. The X.509,
     * Windows and Kerberos names are not email addresses, and they change when the name of the user changes.
     */
    public function isSupported(): bool
    {
        return in_array($this, [self::Unspecified, self::EmailAddress, self::Persistent], true);
    }
}

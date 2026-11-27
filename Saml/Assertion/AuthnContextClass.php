<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

enum AuthnContextClass: string
{
    case Unspecified = 'urn:oasis:names:tc:SAML:2.0:ac:classes:unspecified';
    case Password = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Password';
    case PasswordProtectedTransport = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport';
    case InternetProtocol = 'urn:oasis:names:tc:SAML:2.0:ac:classes:InternetProtocol';
    case InternetProtocolPassword = 'urn:oasis:names:tc:SAML:2.0:ac:classes:InternetProtocolPassword';
    case Kerberos = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Kerberos';
    case MobileTwoFactorContract = 'urn:oasis:names:tc:SAML:2.0:ac:classes:MobileTwoFactorContract';
    case PreviousSession = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PreviousSession';
    case Smartcard = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Smartcard';
    case SmartcardPki = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SmartcardPKI';
    case SoftwarePki = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SoftwarePKI';
    case TimeSyncToken = 'urn:oasis:names:tc:SAML:2.0:ac:classes:TimeSyncToken';
    case TlsClient = 'urn:oasis:names:tc:SAML:2.0:ac:classes:TLSClient';
    case X509 = 'urn:oasis:names:tc:SAML:2.0:ac:classes:X509';

    /**
     * Tell if a provider may request the class, and if a response may report it for a request.
     *
     * An unspecified class means the same as no request. A password class lets the IdP use an unprotected transport.
     * An Internet Protocol class authenticates a network address instead of a user. A previous session conflicts with
     * the forced authentication that the module requests. Almost no IdP implements the Internet Protocol and password
     * class or the smartcard class without a PKI.
     */
    public function isSupported(): bool
    {
        return !in_array(
            $this,
            [
                self::Unspecified,
                self::Password,
                self::InternetProtocol,
                self::InternetProtocolPassword,
                self::PreviousSession,
                self::Smartcard,
            ],
            true
        );
    }
}

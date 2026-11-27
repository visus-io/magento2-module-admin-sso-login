<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

/**
 * The first four cases are the top-level codes. The other cases are second-level codes.
 */
enum StatusCodeValue: string
{
    case Success = 'urn:oasis:names:tc:SAML:2.0:status:Success';
    case Requester = 'urn:oasis:names:tc:SAML:2.0:status:Requester';
    case Responder = 'urn:oasis:names:tc:SAML:2.0:status:Responder';
    case VersionMismatch = 'urn:oasis:names:tc:SAML:2.0:status:VersionMismatch';
    case AuthnFailed = 'urn:oasis:names:tc:SAML:2.0:status:AuthnFailed';
    case InvalidAttrNameOrValue = 'urn:oasis:names:tc:SAML:2.0:status:InvalidAttrNameOrValue';
    case InvalidNameIdPolicy = 'urn:oasis:names:tc:SAML:2.0:status:InvalidNameIDPolicy';
    case NoAuthnContext = 'urn:oasis:names:tc:SAML:2.0:status:NoAuthnContext';
    case NoAvailableIdp = 'urn:oasis:names:tc:SAML:2.0:status:NoAvailableIDP';
    case NoPassive = 'urn:oasis:names:tc:SAML:2.0:status:NoPassive';
    case NoSupportedIdp = 'urn:oasis:names:tc:SAML:2.0:status:NoSupportedIDP';
    case PartialLogout = 'urn:oasis:names:tc:SAML:2.0:status:PartialLogout';
    case ProxyCountExceeded = 'urn:oasis:names:tc:SAML:2.0:status:ProxyCountExceeded';
    case RequestDenied = 'urn:oasis:names:tc:SAML:2.0:status:RequestDenied';
    case RequestUnsupported = 'urn:oasis:names:tc:SAML:2.0:status:RequestUnsupported';
    case RequestVersionDeprecated = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionDeprecated';
    case RequestVersionTooHigh = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionTooHigh';
    case RequestVersionTooLow = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionTooLow';
    case ResourceNotRecognized = 'urn:oasis:names:tc:SAML:2.0:status:ResourceNotRecognized';
    case TooManyResponses = 'urn:oasis:names:tc:SAML:2.0:status:TooManyResponses';
    case UnknownAttrProfile = 'urn:oasis:names:tc:SAML:2.0:status:UnknownAttrProfile';
    case UnknownPrincipal = 'urn:oasis:names:tc:SAML:2.0:status:UnknownPrincipal';
    case UnsupportedBinding = 'urn:oasis:names:tc:SAML:2.0:status:UnsupportedBinding';
}

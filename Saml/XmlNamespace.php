<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml;

/**
 * XML namespaces of the SAML 2.0 documents.
 */
enum XmlNamespace: string
{
    case Assertion = 'urn:oasis:names:tc:SAML:2.0:assertion';
    case Protocol = 'urn:oasis:names:tc:SAML:2.0:protocol';
    case Metadata = 'urn:oasis:names:tc:SAML:2.0:metadata';
    case Signature = 'http://www.w3.org/2000/09/xmldsig#';
    case Encryption = 'http://www.w3.org/2001/04/xmlenc#';
}

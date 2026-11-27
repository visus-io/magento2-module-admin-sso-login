<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml;

enum Binding: string
{
    case HttpRedirect = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect';
    case HttpPost = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST';
    case HttpArtifact = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Artifact';
    case Soap = 'urn:oasis:names:tc:SAML:2.0:bindings:SOAP';
}

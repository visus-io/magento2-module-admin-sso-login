<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

/**
 * Known canonicalization and transform algorithms of an XML signature.
 */
enum CanonicalizationAlgorithm: string
{
    case ExclusiveC14n = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    case ExclusiveC14nWithComments = 'http://www.w3.org/2001/10/xml-exc-c14n#WithComments';
    case EnvelopedSignature = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';
}

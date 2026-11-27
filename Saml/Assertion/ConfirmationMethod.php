<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

enum ConfirmationMethod: string
{
    case Bearer = 'urn:oasis:names:tc:SAML:2.0:cm:bearer';
    case HolderOfKey = 'urn:oasis:names:tc:SAML:2.0:cm:holder-of-key';
    case SenderVouches = 'urn:oasis:names:tc:SAML:2.0:cm:sender-vouches';
}

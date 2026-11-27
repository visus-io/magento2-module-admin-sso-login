<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

enum KeyUse: string
{
    case Signing = 'signing';
    case Encryption = 'encryption';
}

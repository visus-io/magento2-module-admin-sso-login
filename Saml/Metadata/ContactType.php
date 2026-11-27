<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

enum ContactType: string
{
    case Technical = 'technical';
    case Support = 'support';
    case Administrative = 'administrative';
    case Billing = 'billing';
    case Other = 'other';
}

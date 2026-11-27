<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * What an SSO login will do to find its admin user.
 */
enum UserMatchOutcome: string
{
    /**
     * An identity links the NameID to an admin user already.
     */
    case Existing = 'existing';

    /**
     * The email address belongs to an admin user, which the login will link.
     */
    case Link = 'link';

    /**
     * The provider provisions users, and the login will create one.
     */
    case Create = 'create';

    /**
     * The module will refuse the login.
     */
    case Refused = 'refused';
}

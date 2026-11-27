<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * What an AuthnRequest is for, which decides what its response may do.
 */
enum RequestPurpose: string
{
    /**
     * A login, which logs the admin user of the response in.
     */
    case Login = 'login';

    /**
     * A test of the provider, which only shows the tester what the provider sent.
     */
    case Test = 'test';

    /**
     * A re-authentication of a logged in admin user, which lets their admin session pass an identity check.
     */
    case Reauth = 'reauth';

    /**
     * Describe the purpose, for the reason of a refusal.
     */
    public function describe(): string
    {
        return match ($this) {
            self::Login => 'a login',
            self::Test => 'a test of the provider',
            self::Reauth => 'a re-authentication',
        };
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use RuntimeException;

/**
 * The module refuses an SSO login.
 *
 * The message is the reason that the login log records. The user receives a generic message instead, so the reason
 * never tells an attacker which check failed.
 */
class LoginException extends RuntimeException
{
}

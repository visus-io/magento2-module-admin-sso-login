<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use RuntimeException;

/**
 * A SAML response is not a document that the module can read.
 *
 * The message describes the problem for the log. It is not for the user.
 */
class ResponseException extends RuntimeException
{
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Exception;

use RuntimeException;

/**
 * A TXT query gave no definitive answer, such as a time-out or a failure of the name server.
 *
 * The message describes the problem for the log. It is not for the user.
 *
 * @api
 */
class TxtLookupException extends RuntimeException
{
}

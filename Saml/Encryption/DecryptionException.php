<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Encryption;

use RuntimeException;

/**
 * An encrypted element is outside the accepted profile, or does not decrypt.
 *
 * The message describes the problem for the log. It is not for the user.
 */
class DecryptionException extends RuntimeException
{
}

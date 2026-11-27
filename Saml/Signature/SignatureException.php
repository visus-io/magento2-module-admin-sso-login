<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Signature;

use RuntimeException;

/**
 * An XML signature is missing, is outside the accepted profile, or does not verify.
 *
 * The message describes the problem for the log. It is not for the user.
 */
class SignatureException extends RuntimeException
{
}

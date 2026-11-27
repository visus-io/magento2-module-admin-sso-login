<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Throwable;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;

/**
 * The module refuses a SAML response. The failure keeps the data that the module read before the refusal.
 *
 * A test of the provider shows the tester the response, also when the module refuses it.
 */
class ResponseFailure extends LoginException
{
    /**
     * @param string $message The reason that the login log records
     * @param ProviderInterface $provider
     * @param string|null $xml The decoded response, if the module decoded it
     * @param ParsedResponse|null $parsed The response, if the module parsed it
     * @param Assertion|null $assertion The assertion, if the module validated it
     * @param Throwable|null $previous
     */
    public function __construct(
        string $message,
        public readonly ProviderInterface $provider,
        public readonly ?string $xml = null,
        public readonly ?ParsedResponse $parsed = null,
        public readonly ?Assertion $assertion = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}

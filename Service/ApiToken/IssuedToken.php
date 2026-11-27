<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ApiToken;

use DateTimeImmutable;

/**
 * A new admin API token of a user that single sign-on manages. Nothing keeps the token itself.
 */
readonly class IssuedToken
{
    /**
     * @param string $token
     * @param DateTimeImmutable $expiresAt In UTC
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        public DateTimeImmutable $expiresAt
    ) {
    }
}

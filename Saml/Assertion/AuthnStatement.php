<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use DateTimeImmutable;

readonly class AuthnStatement
{
    /**
     * @param DateTimeImmutable $authnInstant
     * @param AuthnContext $authnContext
     * @param string|null $sessionIndex
     * @param DateTimeImmutable|null $sessionNotOnOrAfter
     * @param SubjectLocality|null $subjectLocality
     */
    public function __construct(
        public DateTimeImmutable $authnInstant,
        public AuthnContext $authnContext,
        public ?string $sessionIndex = null,
        public ?DateTimeImmutable $sessionNotOnOrAfter = null,
        public ?SubjectLocality $subjectLocality = null
    ) {
    }
}

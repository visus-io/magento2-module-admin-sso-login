<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use DateTimeImmutable;

/**
 * Constraints of a SAML subject confirmation.
 */
readonly class SubjectConfirmationData
{
    /**
     * @param DateTimeImmutable|null $notBefore
     * @param DateTimeImmutable|null $notOnOrAfter
     * @param string|null $recipient The URL to which the IdP sends the assertion
     * @param string|null $inResponseTo The ID of the request that the assertion answers
     * @param string|null $address The network address of the user
     */
    public function __construct(
        public ?DateTimeImmutable $notBefore = null,
        public ?DateTimeImmutable $notOnOrAfter = null,
        public ?string $recipient = null,
        public ?string $inResponseTo = null,
        public ?string $address = null
    ) {
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use DateTimeImmutable;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Encryption\EncryptedElement;
use Visus\AdminSsoLogin\Saml\Signature\Signature;

readonly class Response
{
    /**
     * @param string $id
     * @param DateTimeImmutable $issueInstant
     * @param Status $status
     * @param string $version
     * @param string|null $inResponseTo The ID of the request that the response answers
     * @param string|null $destination The URL to which the IdP sends the response
     * @param string|null $consent The consent URI
     * @param NameId|null $issuer
     * @param Signature|null $signature
     * @param Assertion[] $assertions
     * @param EncryptedElement[] $encryptedAssertions
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $issueInstant,
        public Status $status,
        public string $version = '2.0',
        public ?string $inResponseTo = null,
        public ?string $destination = null,
        public ?string $consent = null,
        public ?NameId $issuer = null,
        public ?Signature $signature = null,
        public array $assertions = [],
        public array $encryptedAssertions = []
    ) {
    }
}

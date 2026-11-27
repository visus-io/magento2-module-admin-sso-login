<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

readonly class SubjectConfirmation
{
    /**
     * @param string $method The confirmation method URI
     * @param NameId|null $nameId
     * @param SubjectConfirmationData|null $data
     */
    public function __construct(
        public string $method,
        public ?NameId $nameId = null,
        public ?SubjectConfirmationData $data = null
    ) {
    }
}

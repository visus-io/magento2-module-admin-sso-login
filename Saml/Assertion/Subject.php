<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use Visus\AdminSsoLogin\Saml\Encryption\EncryptedElement;

readonly class Subject
{
    /**
     * @param NameId|null $nameId
     * @param EncryptedElement|null $encryptedId
     * @param SubjectConfirmation[] $subjectConfirmations
     */
    public function __construct(
        public ?NameId $nameId = null,
        public ?EncryptedElement $encryptedId = null,
        public array $subjectConfirmations = []
    ) {
    }
}

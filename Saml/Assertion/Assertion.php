<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use DateTimeImmutable;
use Visus\AdminSsoLogin\Saml\Signature\Signature;

readonly class Assertion
{
    /**
     * @param string $id
     * @param DateTimeImmutable $issueInstant
     * @param NameId $issuer
     * @param string $version
     * @param Signature|null $signature
     * @param Subject|null $subject
     * @param Conditions|null $conditions
     * @param AuthnStatement[] $authnStatements
     * @param AttributeStatement[] $attributeStatements
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $issueInstant,
        public NameId $issuer,
        public string $version = '2.0',
        public ?Signature $signature = null,
        public ?Subject $subject = null,
        public ?Conditions $conditions = null,
        public array $authnStatements = [],
        public array $attributeStatements = []
    ) {
    }

    /**
     * Get the attributes of all the attribute statements.
     *
     * @return Attribute[]
     */
    public function getAttributes(): array
    {
        $attributes = [];
        foreach ($this->attributeStatements as $statement) {
            array_push($attributes, ...$statement->attributes);
        }

        return $attributes;
    }
}

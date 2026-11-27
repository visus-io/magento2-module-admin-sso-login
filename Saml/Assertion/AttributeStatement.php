<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Assertion;

use Visus\AdminSsoLogin\Saml\Encryption\EncryptedElement;

readonly class AttributeStatement
{
    /**
     * @param Attribute[] $attributes
     * @param EncryptedElement[] $encryptedAttributes
     */
    public function __construct(
        public array $attributes = [],
        public array $encryptedAttributes = []
    ) {
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DOMElement;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;

/**
 * An assertion that the module decrypted, with its element for the check of its signature.
 */
readonly class DecryptedAssertion
{
    /**
     * @param Assertion $assertion
     * @param DOMElement $element The decrypted Assertion element, in a document of its own
     */
    public function __construct(
        public Assertion $assertion,
        public DOMElement $element
    ) {
    }
}

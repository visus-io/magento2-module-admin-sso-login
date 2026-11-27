<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use DOMElement;

/**
 * A SAML response, with the elements that its signatures cover.
 */
readonly class ParsedResponse
{
    /**
     * @param Response $response
     * @param DOMElement $element The Response element
     * @param DOMElement[] $assertionElements The Assertion elements, in the order of $response->assertions
     * @param int $encryptedAssertionCount The number of EncryptedAssertion elements, which the parser does not read
     * @param DOMElement[] $encryptedAssertionElements The EncryptedAssertion elements, which the validator decrypts
     */
    public function __construct(
        public Response $response,
        public DOMElement $element,
        public array $assertionElements,
        public int $encryptedAssertionCount,
        public array $encryptedAssertionElements = []
    ) {
    }
}

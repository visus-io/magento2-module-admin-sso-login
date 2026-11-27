<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;

/**
 * A SAML response that answers a request of this browser, with a valid assertion and its resolved attributes.
 */
readonly class ProcessedResponse
{
    /**
     * @param ProviderInterface $provider
     * @param RequestPurpose $purpose
     * @param string $xml The decoded response
     * @param ParsedResponse $parsed
     * @param AuthnRequestInterface $request The request that the response answers, which the module accepted
     * @param Assertion $assertion The validated assertion
     * @param ResolvedAttributes $resolved
     * @param string|null $email The email address of the user, if the response gives one
     * @param bool $isPhishingResistant True if the user authenticated with a phishing-resistant method
     */
    public function __construct(
        public ProviderInterface $provider,
        public RequestPurpose $purpose,
        public string $xml,
        public ParsedResponse $parsed,
        public AuthnRequestInterface $request,
        public Assertion $assertion,
        public ResolvedAttributes $resolved,
        public ?string $email,
        public bool $isPhishingResistant
    ) {
    }

    /**
     * Get the NameID of the validated assertion.
     */
    public function getNameId(): NameId
    {
        return $this->assertion->subject->nameId;
    }
}

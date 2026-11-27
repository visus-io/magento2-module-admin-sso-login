<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * What a test of a provider received from the identity provider, and what a login will do with it.
 *
 * A failed test still has the data that it could read. The data of a response that failed the checks is not verified.
 */
readonly class TestResult
{
    /**
     * @param int $testerId The admin user who tests the provider
     * @param int|null $providerId
     * @param string|null $providerName
     * @param string|null $failureReason Null when the response passed all the checks
     * @param bool $isVerified True if the response passed the checks, so its data comes from the provider
     * @param string|null $issuer
     * @param array{value:string,format:string|null}|null $nameId
     * @param string|null $authnContextClass
     * @param bool|null $isPhishingResistant True if the IdP used a phishing-resistant method, so that a login skips
     *     the 2FA of Magento. Null for a response that failed the checks.
     * @param string|null $sessionNotOnOrAfter
     * @param array<int,array{name:string,friendlyName:string|null,values:string[]}> $attributes
     * @param array<string,mixed>|null $mapped What the mapping of the provider gives, for a verified response
     * @param array<string,mixed>|null $userMatch The admin user that a login will find, for a verified response
     * @param string|null $rawXml The XML of the response, indented
     */
    public function __construct(
        public int $testerId,
        public ?int $providerId,
        public ?string $providerName,
        public ?string $failureReason,
        public bool $isVerified = false,
        public ?string $issuer = null,
        public ?array $nameId = null,
        public ?string $authnContextClass = null,
        public ?bool $isPhishingResistant = null,
        public ?string $sessionNotOnOrAfter = null,
        public array $attributes = [],
        public ?array $mapped = null,
        public ?array $userMatch = null,
        public ?string $rawXml = null
    ) {
    }

    /**
     * Get the result as the JSON data of the result page.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'tester_id' => $this->testerId,
            'provider_id' => $this->providerId,
            'provider_name' => $this->providerName,
            'success' => $this->failureReason === null,
            'failure_reason' => $this->failureReason,
            'verified' => $this->isVerified,
            'issuer' => $this->issuer,
            'name_id' => $this->nameId,
            'authn_context_class' => $this->authnContextClass,
            'phishing_resistant' => $this->isPhishingResistant,
            'session_not_on_or_after' => $this->sessionNotOnOrAfter,
            'attributes' => $this->attributes,
            'mapped' => $this->mapped,
            'user_match' => $this->userMatch,
            'raw_xml' => $this->rawXml,
        ];
    }
}

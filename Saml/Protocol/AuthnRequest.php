<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use DateTimeImmutable;
use Visus\AdminSsoLogin\Saml\Assertion\Conditions;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Assertion\Subject;
use Visus\AdminSsoLogin\Saml\Signature\Signature;

readonly class AuthnRequest
{
    /**
     * @param string $id
     * @param DateTimeImmutable $issueInstant
     * @param string $version
     * @param string|null $destination The URL to which the SP sends the request
     * @param string|null $consent The consent URI
     * @param NameId|null $issuer
     * @param Signature|null $signature
     * @param Subject|null $subject
     * @param NameIdPolicy|null $nameIdPolicy
     * @param Conditions|null $conditions
     * @param RequestedAuthnContext|null $requestedAuthnContext
     * @param bool|null $forceAuthn
     * @param bool|null $isPassive
     * @param string|null $protocolBinding The binding URI for the response
     * @param int|null $assertionConsumerServiceIndex
     * @param string|null $assertionConsumerServiceUrl
     * @param int|null $attributeConsumingServiceIndex
     * @param string|null $providerName The readable name of the SP
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $issueInstant,
        public string $version = '2.0',
        public ?string $destination = null,
        public ?string $consent = null,
        public ?NameId $issuer = null,
        public ?Signature $signature = null,
        public ?Subject $subject = null,
        public ?NameIdPolicy $nameIdPolicy = null,
        public ?Conditions $conditions = null,
        public ?RequestedAuthnContext $requestedAuthnContext = null,
        public ?bool $forceAuthn = null,
        public ?bool $isPassive = null,
        public ?string $protocolBinding = null,
        public ?int $assertionConsumerServiceIndex = null,
        public ?string $assertionConsumerServiceUrl = null,
        public ?int $attributeConsumingServiceIndex = null,
        public ?string $providerName = null
    ) {
    }
}

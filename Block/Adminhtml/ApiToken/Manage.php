<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\ApiToken;

use IntlDateFormatter;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken\Create;
use Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken\Revoke;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Content of the API Tokens page: the state of the feature for the logged in admin user, their unexpired tokens, and
 * the buttons that create and revoke tokens.
 */
class Manage extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::api-token/manage.phtml';

    /**
     * @param Context $context
     * @param AuthSession $authSession
     * @param Config $config
     * @param IdentityVerification $identityVerification
     * @param TokenIssuer $tokenIssuer
     * @param JsonHexTag $json
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly AuthSession $authSession,
        private readonly Config $config,
        private readonly IdentityVerification $identityVerification,
        private readonly TokenIssuer $tokenIssuer,
        private readonly JsonHexTag $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Tell if the configuration lets users receive API tokens for single sign-on accounts.
     */
    public function isEnabled(): bool
    {
        return $this->config->isApiTokenEnabled();
    }

    /**
     * Tell if single sign-on manages the logged in admin user.
     */
    public function isManaged(): bool
    {
        return $this->identityVerification->isManaged();
    }

    /**
     * Get the lifetime of a token, in minutes.
     */
    public function getLifetime(): int
    {
        return $this->config->getApiTokenLifetime();
    }

    /**
     * Get the unexpired tokens of the logged in admin user, with their times formatted for the admin locale.
     *
     * @return array<int,array{issued_at:string,expires_at:string,ip_address:string}>
     */
    public function getTokens(): array
    {
        $user = $this->authSession->getUser();
        if (!$user instanceof User) {
            return [];
        }

        try {
            $tokens = $this->tokenIssuer->getActive($user);
        } catch (LocalizedException) {
            return [];
        }

        return array_map(
            fn (array $token): array => [
                'issued_at' => $this->formatUtcTime($token['issued_at']),
                'expires_at' => $this->formatUtcTime($token['expires_at']),
                'ip_address' => (string)$token['ip_address'],
            ],
            $tokens
        );
    }

    /**
     * Get the URL that revokes the tokens.
     */
    public function getRevokeUrl(): string
    {
        return $this->getUrl(Revoke::ROUTE);
    }

    /**
     * Get the x-magento-init configuration of the buttons.
     */
    public function getInitJson(): string
    {
        return (string)$this->json->serialize([
            '#visus-sso-api-token' => [
                'Visus_AdminSsoLogin/js/api-token' => [
                    'createUrl' => $this->getUrl(Create::ROUTE),
                    'revokeUrl' => $this->getRevokeUrl(),
                ],
            ],
        ]);
    }

    /**
     * Format a time in UTC for the admin locale and time zone.
     *
     * @param \DateTimeInterface $time
     */
    private function formatUtcTime(\DateTimeInterface $time): string
    {
        return $this->_localeDate->formatDateTime($time, IntlDateFormatter::MEDIUM, IntlDateFormatter::MEDIUM);
    }
}

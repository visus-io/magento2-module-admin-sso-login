<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\System\Message;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryCheck;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryStatus;

/**
 * System message that warns the admins when the service provider certificate expires soon or has expired.
 */
class SpKeyExpiry implements MessageInterface
{
    private const string ACL_RESOURCE = 'Visus_AdminSsoLogin::sp_key';

    /**
     * @var ExpiryStatus|null
     */
    private ?ExpiryStatus $status = null;

    /**
     * Tells if the check ran, because the message list asks more than one time in each request.
     *
     * @var bool
     */
    private bool $checked = false;

    /**
     * @param ExpiryCheck $expiryCheck
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly ExpiryCheck $expiryCheck,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urlBuilder,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIdentity(): string
    {
        $status = $this->getStatus();
        if ($status === null) {
            return 'visus_admin_sso_sp_key_expiry';
        }

        return hash('sha256', implode(':', [
            'visus_admin_sso_sp_key_expiry',
            $status->key->getKeyId(),
            $status->key->getExpiresAt(),
            $status->isExpired() ? 'expired' : 'expiring',
        ]));
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isDisplayed(): bool
    {
        return $this->authorization->isAllowed(self::ACL_RESOURCE) && $this->getStatus() !== null;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getText(): string
    {
        $status = $this->getStatus();
        if ($status === null) {
            return '';
        }

        return sprintf(
            '<strong>%s.</strong> %s <a href="%s">%s</a>',
            $this->escaper->escapeHtml((string)$status->getTitle()),
            $this->escaper->escapeHtml((string)$status->getDescription()),
            $this->escaper->escapeHtml($this->urlBuilder->getUrl('visus_sso/spkey/index')),
            $this->escaper->escapeHtml((string)__('Manage Service Provider Keys'))
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getSeverity(): int
    {
        return $this->getStatus()?->isExpired() ? self::SEVERITY_CRITICAL : self::SEVERITY_MAJOR;
    }

    /**
     * Get the expiry status. The check runs only one time in each request.
     */
    private function getStatus(): ?ExpiryStatus
    {
        if (!$this->checked) {
            $this->status = $this->expiryCheck->get();
            $this->checked = true;
        }

        return $this->status;
    }
}

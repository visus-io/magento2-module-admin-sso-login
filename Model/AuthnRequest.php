<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AuthnRequest as AuthnRequestResource;

class AuthnRequest extends AbstractModel implements AuthnRequestInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_request';

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(AuthnRequestResource::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getRequestId(): ?string
    {
        return $this->getData(self::REQUEST_ID);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setRequestId(string $requestId): static
    {
        return $this->setData(self::REQUEST_ID, $requestId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getProviderId(): ?int
    {
        $value = $this->getData(self::PROVIDER_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setProviderId(int $providerId): static
    {
        return $this->setData(self::PROVIDER_ID, $providerId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getRelayState(): ?string
    {
        return $this->getData(self::RELAY_STATE);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setRelayState(?string $relayState): static
    {
        return $this->setData(self::RELAY_STATE, $relayState);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getExpiresAt(): ?string
    {
        return $this->getData(self::EXPIRES_AT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setExpiresAt(string $expiresAt): static
    {
        return $this->setData(self::EXPIRES_AT, $expiresAt);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getTestAdminUserId(): ?int
    {
        $value = $this->getData(self::TEST_ADMIN_USER_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setTestAdminUserId(?int $adminUserId): static
    {
        return $this->setData(self::TEST_ADMIN_USER_ID, $adminUserId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getReauthAdminUserId(): ?int
    {
        $value = $this->getData(self::REAUTH_ADMIN_USER_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setReauthAdminUserId(?int $adminUserId): static
    {
        return $this->setData(self::REAUTH_ADMIN_USER_ID, $adminUserId);
    }
}

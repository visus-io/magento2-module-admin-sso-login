<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog as LoginLogResource;

class LoginLog extends AbstractModel implements LoginLogInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_login_log';

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(LoginLogResource::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getLogId(): ?int
    {
        $value = $this->getData(self::LOG_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setLogId(?int $logId): static
    {
        return $this->setData(self::LOG_ID, $logId);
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
    public function setProviderId(?int $providerId): static
    {
        return $this->setData(self::PROVIDER_ID, $providerId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAdminUserId(): ?int
    {
        $value = $this->getData(self::ADMIN_USER_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setAdminUserId(?int $adminUserId): static
    {
        return $this->setData(self::ADMIN_USER_ID, $adminUserId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNameId(): ?string
    {
        return $this->getData(self::NAME_ID);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setNameId(?string $nameId): static
    {
        return $this->setData(self::NAME_ID, $nameId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getEmail(): ?string
    {
        return $this->getData(self::EMAIL);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setEmail(?string $email): static
    {
        return $this->setData(self::EMAIL, $email);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getStatus(): ?string
    {
        return $this->getData(self::STATUS);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setStatus(string $status): static
    {
        return $this->setData(self::STATUS, $status);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getFailureReason(): ?string
    {
        return $this->getData(self::FAILURE_REASON);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setFailureReason(?string $failureReason): static
    {
        return $this->setData(self::FAILURE_REASON, $failureReason);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIpAddress(): ?string
    {
        return $this->getData(self::IP_ADDRESS);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIpAddress(?string $ipAddress): static
    {
        return $this->setData(self::IP_ADDRESS, $ipAddress);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getUserAgent(): ?string
    {
        return $this->getData(self::USER_AGENT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setUserAgent(?string $userAgent): static
    {
        return $this->setData(self::USER_AGENT, $userAgent);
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
    public function isTest(): bool
    {
        return (bool)$this->getData(self::IS_TEST);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIsTest(bool $isTest): static
    {
        return $this->setData(self::IS_TEST, (int)$isTest);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isReauth(): bool
    {
        return (bool)$this->getData(self::IS_REAUTH);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIsReauth(bool $isReauth): static
    {
        return $this->setData(self::IS_REAUTH, (int)$isReauth);
    }
}

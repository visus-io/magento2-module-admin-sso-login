<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKeyLog as ServiceProviderKeyLogResource;

class ServiceProviderKeyLog extends AbstractModel implements ServiceProviderKeyLogInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_sp_key_log';

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(ServiceProviderKeyLogResource::class);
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
    public function getKeyId(): ?int
    {
        $value = $this->getData(self::KEY_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getKeyNumber(): ?int
    {
        $value = $this->getData(self::KEY_NUMBER);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAction(): ?string
    {
        return $this->getData(self::ACTION);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getField(): ?string
    {
        return $this->getData(self::FIELD);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getOldValue(): ?string
    {
        return $this->getData(self::OLD_VALUE);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNewValue(): ?string
    {
        return $this->getData(self::NEW_VALUE);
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
    public function getAdminEmail(): ?string
    {
        return $this->getData(self::ADMIN_EMAIL);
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
    public function getDbUser(): ?string
    {
        return $this->getData(self::DB_USER);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }
}

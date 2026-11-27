<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;

class Identity extends AbstractModel implements IdentityInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_identity';

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(IdentityResource::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIdentityId(): ?int
    {
        $value = $this->getData(self::IDENTITY_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIdentityId(?int $identityId): static
    {
        return $this->setData(self::IDENTITY_ID, $identityId);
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
    public function getAdminUserId(): ?int
    {
        $value = $this->getData(self::ADMIN_USER_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setAdminUserId(int $adminUserId): static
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
    public function setNameId(string $nameId): static
    {
        return $this->setData(self::NAME_ID, $nameId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNameIdHash(): ?string
    {
        return $this->getData(self::NAME_ID_HASH);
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
    public function getAttributes(): array
    {
        $value = $this->getData(self::ATTRIBUTES);

        return is_array($value) ? $value : [];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setAttributes(array $attributes): static
    {
        return $this->setData(self::ATTRIBUTES, $attributes);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getLastLoginAt(): ?string
    {
        return $this->getData(self::LAST_LOGIN_AT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setLastLoginAt(?string $lastLoginAt): static
    {
        return $this->setData(self::LAST_LOGIN_AT, $lastLoginAt);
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
    public function getUpdatedAt(): ?string
    {
        return $this->getData(self::UPDATED_AT);
    }
}

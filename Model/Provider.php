<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider as ProviderResource;

class Provider extends AbstractModel implements ProviderInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_provider';

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(ProviderResource::class);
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
    public function getCode(): ?string
    {
        return $this->getData(self::CODE);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setCode(string $code): static
    {
        return $this->setData(self::CODE, $code);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getName(): ?string
    {
        return $this->getData(self::NAME);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setName(string $name): static
    {
        return $this->setData(self::NAME, $name);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isActive(): bool
    {
        return (bool)$this->getData(self::IS_ACTIVE);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIsActive(bool $isActive): static
    {
        return $this->setData(self::IS_ACTIVE, $isActive);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIdpEntityId(): ?string
    {
        return $this->getData(self::IDP_ENTITY_ID);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIdpEntityId(?string $idpEntityId): static
    {
        return $this->setData(self::IDP_ENTITY_ID, $idpEntityId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIdpSsoUrl(): ?string
    {
        return $this->getData(self::IDP_SSO_URL);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIdpSsoUrl(?string $idpSsoUrl): static
    {
        return $this->setData(self::IDP_SSO_URL, $idpSsoUrl);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getIdpX509Cert(): ?string
    {
        return $this->getData(self::IDP_X509_CERT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setIdpX509Cert(?string $idpX509Cert): static
    {
        return $this->setData(self::IDP_X509_CERT, $idpX509Cert);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNameIdFormat(): ?string
    {
        return $this->getData(self::NAME_ID_FORMAT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setNameIdFormat(?string $nameIdFormat): static
    {
        return $this->setData(self::NAME_ID_FORMAT, $nameIdFormat);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isAutoProvision(): bool
    {
        return (bool)$this->getData(self::AUTO_PROVISION);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setAutoProvision(bool $autoProvision): static
    {
        return $this->setData(self::AUTO_PROVISION, $autoProvision);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getDefaultRoleId(): ?int
    {
        $value = $this->getData(self::DEFAULT_ROLE_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setDefaultRoleId(?int $defaultRoleId): static
    {
        return $this->setData(self::DEFAULT_ROLE_ID, $defaultRoleId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getSettings(): array
    {
        $value = $this->getData(self::SETTINGS);

        return is_array($value) ? $value : [];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setSettings(array $settings): static
    {
        return $this->setData(self::SETTINGS, $settings);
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

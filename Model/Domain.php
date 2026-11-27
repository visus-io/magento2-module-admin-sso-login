<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Throwable;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;

class Domain extends AbstractModel implements DomainInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_domain';

    /**
     * @var EncryptorInterface
     */
    private readonly EncryptorInterface $encryptor;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param EncryptorInterface $encryptor
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        EncryptorInterface $encryptor,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->encryptor = $encryptor;
        parent::__construct($context, $registry, $resource, $resourceCollection, $data);
    }

    /**
     * @inheritDoc
     *
     * @throws LocalizedException
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init(DomainResource::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getDomainId(): ?int
    {
        $value = $this->getData(self::DOMAIN_ID);

        return $value === null ? null : (int)$value;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setDomainId(?int $domainId): static
    {
        return $this->setData(self::DOMAIN_ID, $domainId);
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
    public function getDomain(): ?string
    {
        return $this->getData(self::DOMAIN);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setDomain(string $domain): static
    {
        return $this->setData(self::DOMAIN, $domain);
    }

    /**
     * Get the decrypted verification key.
     *
     * The model holds only the encrypted key. Each read decrypts the key. A key that cannot be decrypted, such as a key
     * of another encryption key, counts as no key.
     */
    #[\Override]
    public function getVerificationKey(): ?string
    {
        $value = (string)$this->getData(self::VERIFICATION_KEY);
        if ($value === '') {
            return null;
        }

        try {
            $key = $this->encryptor->decrypt($value);
        } catch (Throwable) {
            return null;
        }

        return $key === '' ? null : $key;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getVerificationRecord(): ?string
    {
        $key = $this->getVerificationKey();

        return $key === null ? null : self::TXT_RECORD_KEY . '=' . $key;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isVerified(): bool
    {
        return (bool)$this->getData(self::IS_VERIFIED);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getVerifiedAt(): ?string
    {
        return $this->getData(self::VERIFIED_AT);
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

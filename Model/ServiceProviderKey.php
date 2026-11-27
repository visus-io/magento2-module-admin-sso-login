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
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as ServiceProviderKeyResource;

class ServiceProviderKey extends AbstractModel implements ServiceProviderKeyInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'visus_admin_sso_sp_key';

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
     * @throws LocalizedException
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
        $this->_init(ServiceProviderKeyResource::class);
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
    public function setKeyId(?int $keyId): static
    {
        return $this->setData(self::KEY_ID, $keyId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getX509Cert(): ?string
    {
        return $this->getData(self::X509_CERT);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setX509Cert(string $x509Cert): static
    {
        $details = openssl_x509_parse($x509Cert);
        $expiresAt = is_array($details) ? gmdate('Y-m-d H:i:s', (int)$details['validTo_time_t']) : null;

        return $this->setData(self::X509_CERT, $x509Cert)->setData(self::EXPIRES_AT, $expiresAt);
    }

    /**
     * Get the decrypted SP private key in PEM format.
     *
     * The model holds only the encrypted key. Each read decrypts the key, and the model data never contains the
     * decrypted key.
     */
    #[\Override]
    public function getPrivateKey(): ?string
    {
        $value = $this->getData(self::PRIVATE_KEY);

        return $value === null ? null : $this->encryptor->decrypt($value);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function setPrivateKey(#[\SensitiveParameter] string $privateKey): static
    {
        return $this->setData(self::PRIVATE_KEY, $this->encryptor->encrypt($privateKey));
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
    public function getExpiresAt(): ?string
    {
        return $this->getData(self::EXPIRES_AT);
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

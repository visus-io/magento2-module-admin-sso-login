<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Exception;
use Magento\Framework\Data\Collection;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as ServiceProviderKeyResource;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\CollectionFactory;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ServiceProviderKeyRepository implements ServiceProviderKeyRepositoryInterface
{
    /**
     * @param ServiceProviderKeyResource $resource
     * @param ServiceProviderKeyFactory $serviceProviderKeyFactory
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly ServiceProviderKeyResource $resource,
        private readonly ServiceProviderKeyFactory $serviceProviderKeyFactory,
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(ServiceProviderKeyInterface $serviceProviderKey): ServiceProviderKeyInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$serviceProviderKey instanceof ServiceProviderKey) {
            throw new CouldNotSaveException(
                __('The SSO service provider key must be an instance of %1.', ServiceProviderKey::class)
            );
        }

        if ($serviceProviderKey->getExpiresAt() === null) {
            throw new CouldNotSaveException(
                __('The SSO service provider key must have a certificate that the module can read.')
            );
        }

        try {
            $this->resource->save($serviceProviderKey);
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $serviceProviderKey;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getById(int $keyId): ServiceProviderKeyInterface
    {
        $serviceProviderKey = $this->serviceProviderKeyFactory->create();
        $this->resource->load($serviceProviderKey, $keyId);
        if (!$serviceProviderKey->getId()) {
            throw new NoSuchEntityException(
                __('The SSO service provider key with the "%1" ID does not exist.', $keyId)
            );
        }

        return $serviceProviderKey;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getActiveList(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(ServiceProviderKeyInterface::IS_ACTIVE, 1);
        $collection->setOrder(ServiceProviderKeyInterface::KEY_ID, Collection::SORT_ORDER_DESC);

        return array_values($collection->getItems());
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getSigningList(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(ServiceProviderKeyInterface::IS_ACTIVE, 1);

        // The column holds the expiry in UTC.
        $collection->addFieldToFilter(ServiceProviderKeyInterface::EXPIRES_AT, ['gt' => gmdate('Y-m-d H:i:s')]);
        $collection->setOrder(ServiceProviderKeyInterface::KEY_ID, Collection::SORT_ORDER_DESC);

        return array_values($collection->getItems());
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function delete(ServiceProviderKeyInterface $serviceProviderKey): bool
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$serviceProviderKey instanceof ServiceProviderKey) {
            throw new CouldNotDeleteException(
                __('The SSO service provider key must be an instance of %1.', ServiceProviderKey::class)
            );
        }

        try {
            $this->resource->delete($serviceProviderKey);
        } catch (Exception $exception) {
            throw new CouldNotDeleteException(__($exception->getMessage()), $exception);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteById(int $keyId): bool
    {
        return $this->delete($this->getById($keyId));
    }
}

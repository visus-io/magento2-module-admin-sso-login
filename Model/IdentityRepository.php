<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Exception;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentitySearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\IdentitySearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity\CollectionFactory;
use Visus\AdminSsoLogin\Service\Identity\NameIdHasher;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class IdentityRepository implements IdentityRepositoryInterface
{
    /**
     * @param IdentityResource $resource
     * @param IdentityFactory $identityFactory
     * @param CollectionFactory $collectionFactory
     * @param IdentitySearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     * @param NameIdHasher $nameIdHasher
     */
    public function __construct(
        private readonly IdentityResource $resource,
        private readonly IdentityFactory $identityFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly IdentitySearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
        private readonly NameIdHasher $nameIdHasher
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(IdentityInterface $identity): IdentityInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$identity instanceof Identity) {
            throw new CouldNotSaveException(__('The SSO identity must be an instance of %1.', Identity::class));
        }

        try {
            $this->resource->save($identity);
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $identity;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getById(int $identityId): IdentityInterface
    {
        $identity = $this->identityFactory->create();
        $this->resource->load($identity, $identityId);
        if (!$identity->getId()) {
            throw new NoSuchEntityException(__('The SSO identity with the "%1" ID does not exist.', $identityId));
        }

        return $identity;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getByProviderAndNameId(int $providerId, string $nameId): IdentityInterface
    {
        $identityId = $this->resource->getIdByProviderAndNameIdHash($providerId, $this->nameIdHasher->hash($nameId));
        if ($identityId === null) {
            throw new NoSuchEntityException(
                __('The provider with the "%1" ID has no SSO identity for this NameID.', $providerId)
            );
        }

        return $this->getById($identityId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getByProviderAndAdminUser(int $providerId, int $adminUserId): IdentityInterface
    {
        $identityId = $this->resource->getIdByProviderAndAdminUser($providerId, $adminUserId);
        if ($identityId === null) {
            throw new NoSuchEntityException(
                __(
                    'The admin user with the "%1" ID has no SSO identity for the provider with the "%2" ID.',
                    $adminUserId,
                    $providerId
                )
            );
        }

        return $this->getById($identityId);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): IdentitySearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        $searchResults = $this->searchResultsFactory->create();
        $searchResults->setSearchCriteria($searchCriteria);
        $searchResults->setItems($collection->getItems());
        $searchResults->setTotalCount($collection->getSize());

        return $searchResults;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function delete(IdentityInterface $identity): bool
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$identity instanceof Identity) {
            throw new CouldNotDeleteException(__('The SSO identity must be an instance of %1.', Identity::class));
        }

        try {
            $this->resource->delete($identity);
        } catch (Exception $exception) {
            throw new CouldNotDeleteException(__($exception->getMessage()), $exception);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteById(int $identityId): bool
    {
        return $this->delete($this->getById($identityId));
    }
}

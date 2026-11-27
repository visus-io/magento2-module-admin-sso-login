<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Exception;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory as DomainCollectionFactory;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider as ProviderResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Provider\Validator;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ProviderRepository implements ProviderRepositoryInterface
{
    /**
     * @param ProviderResource $resource
     * @param ProviderFactory $providerFactory
     * @param CollectionFactory $collectionFactory
     * @param ProviderSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     * @param Validator $validator
     * @param DomainCollectionFactory $domainCollectionFactory
     * @param Settings $settings
     */
    public function __construct(
        private readonly ProviderResource $resource,
        private readonly ProviderFactory $providerFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly ProviderSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
        private readonly Validator $validator,
        private readonly DomainCollectionFactory $domainCollectionFactory,
        private readonly Settings $settings
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(ProviderInterface $provider): ProviderInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$provider instanceof Provider) {
            throw new CouldNotSaveException(__('The SSO provider must be an instance of %1.', Provider::class));
        }

        $errors = $this->validator->validate($provider);
        if ($errors) {
            throw new CouldNotSaveException(__(implode(' ', array_map('strval', $errors))));
        }

        // The stored JSON always has the same keys in the same order, so the change log shows only real changes.
        $provider->setSettings($this->settings->normalize($provider->getSettings()));

        try {
            $this->resource->save($provider);
        } catch (AlreadyExistsException $exception) {
            throw new CouldNotSaveException(
                __('An SSO provider with the "%1" code already exists.', $provider->getCode()),
                $exception
            );
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $provider;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getById(int $providerId): ProviderInterface
    {
        $provider = $this->providerFactory->create();
        $this->resource->load($provider, $providerId);
        if (!$provider->getId()) {
            throw new NoSuchEntityException(__('The SSO provider with the "%1" ID does not exist.', $providerId));
        }

        return $provider;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getByCode(string $code): ProviderInterface
    {
        $provider = $this->providerFactory->create();
        $this->resource->load($provider, $code, ProviderInterface::CODE);
        if (!$provider->getId()) {
            throw new NoSuchEntityException(__('The SSO provider with the "%1" code does not exist.', $code));
        }

        return $provider;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): ProviderSearchResultsInterface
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
    public function delete(ProviderInterface $provider): bool
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$provider instanceof Provider) {
            throw new CouldNotDeleteException(__('The SSO provider must be an instance of %1.', Provider::class));
        }

        $domainCount = $this->countDomains((int)$provider->getProviderId());
        if ($domainCount > 0) {
            throw new CouldNotDeleteException(__(
                'The "%1" SSO provider has %2 domain(s). Remove its domains, then delete the provider.',
                $provider->getCode(),
                $domainCount
            ));
        }

        try {
            $this->resource->delete($provider);
        } catch (Exception $exception) {
            throw new CouldNotDeleteException(__($exception->getMessage()), $exception);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteById(int $providerId): bool
    {
        return $this->delete($this->getById($providerId));
    }

    /**
     * Count the domains of a provider.
     *
     * The domain foreign key prevents the delete of a provider that has domains.
     *
     * @param int $providerId
     */
    private function countDomains(int $providerId): int
    {
        $collection = $this->domainCollectionFactory->create();
        $collection->addFieldToFilter(DomainInterface::PROVIDER_ID, $providerId);

        return $collection->getSize();
    }
}

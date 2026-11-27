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
use Visus\AdminSsoLogin\Api\Data\DomainSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\DomainSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class DomainRepository implements DomainRepositoryInterface
{
    /**
     * @param DomainResource $resource
     * @param DomainFactory $domainFactory
     * @param CollectionFactory $collectionFactory
     * @param DomainSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     * @param DomainNormalizer $domainNormalizer
     */
    public function __construct(
        private readonly DomainResource $resource,
        private readonly DomainFactory $domainFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly DomainSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
        private readonly DomainNormalizer $domainNormalizer
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(DomainInterface $domain): DomainInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$domain instanceof Domain) {
            throw new CouldNotSaveException(__('The SSO domain must be an instance of %1.', Domain::class));
        }

        $domain->setDomain($this->domainNormalizer->normalize((string)$domain->getDomain()));
        if (!$this->domainNormalizer->isValid((string)$domain->getDomain())) {
            throw new CouldNotSaveException(
                __(
                    '"%1" is not a valid email domain. Use a domain such as "example.com".',
                    (string)$domain->getDomain()
                )
            );
        }

        if (!$domain->getProviderId()) {
            throw new CouldNotSaveException(__('Select the SSO provider of the domain.'));
        }

        // The resource model skips a save without changes, and with it the creation of a missing verification key.
        $domain->setHasDataChanges(true);

        try {
            $this->resource->save($domain);
        } catch (AlreadyExistsException $exception) {
            throw new CouldNotSaveException(
                __('The "%1" domain already has an SSO provider.', $domain->getDomain()),
                $exception
            );
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $domain;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getById(int $domainId): DomainInterface
    {
        $domain = $this->domainFactory->create();
        $this->resource->load($domain, $domainId);
        if (!$domain->getId()) {
            throw new NoSuchEntityException(__('The SSO domain with the "%1" ID does not exist.', $domainId));
        }

        return $domain;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getByDomain(string $domain): DomainInterface
    {
        $domainId = $this->resource->getIdByDomain($domain);
        if ($domainId === null) {
            throw new NoSuchEntityException(
                __('The "%1" domain is not assigned to an SSO provider.', $this->domainNormalizer->normalize($domain))
            );
        }

        $entity = $this->getById($domainId);
        if (!$entity->isVerified()) {
            throw new NoSuchEntityException(
                __('The "%1" domain is not verified.', $entity->getDomain())
            );
        }

        return $entity;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getByEmail(string $email): DomainInterface
    {
        $at = strrpos($email, '@');
        $domain = $at === false ? '' : $this->domainNormalizer->normalize(substr($email, $at + 1));
        if ($domain === '') {
            throw new NoSuchEntityException(__('The email address has no domain.'));
        }

        return $this->getByDomain($domain);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getList(SearchCriteriaInterface $searchCriteria): DomainSearchResultsInterface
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
    public function delete(DomainInterface $domain): bool
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$domain instanceof Domain) {
            throw new CouldNotDeleteException(__('The SSO domain must be an instance of %1.', Domain::class));
        }

        try {
            $this->resource->delete($domain);
        } catch (Exception $exception) {
            throw new CouldNotDeleteException(__($exception->getMessage()), $exception);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteById(int $domainId): bool
    {
        return $this->delete($this->getById($domainId));
    }
}

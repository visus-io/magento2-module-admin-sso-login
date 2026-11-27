<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterface;

/**
 * Repository of the SAML identity providers.
 *
 * @api
 */
interface ProviderRepositoryInterface
{
    /**
     * Save the provider.
     *
     * @param ProviderInterface $provider
     * @throws CouldNotSaveException
     */
    public function save(ProviderInterface $provider): ProviderInterface;

    /**
     * Get the provider by ID.
     *
     * @param int $providerId
     * @throws NoSuchEntityException
     */
    public function getById(int $providerId): ProviderInterface;

    /**
     * Get the provider by code.
     *
     * @param string $code
     * @throws NoSuchEntityException
     */
    public function getByCode(string $code): ProviderInterface;

    /**
     * Get the providers that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): ProviderSearchResultsInterface;

    /**
     * Delete the provider.
     *
     * @param ProviderInterface $provider
     * @throws CouldNotDeleteException
     */
    public function delete(ProviderInterface $provider): bool;

    /**
     * Delete the provider by ID.
     *
     * @param int $providerId
     * @throws CouldNotDeleteException
     * @throws NoSuchEntityException
     */
    public function deleteById(int $providerId): bool;
}

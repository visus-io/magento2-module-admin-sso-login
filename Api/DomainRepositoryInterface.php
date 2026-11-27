<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\DomainSearchResultsInterface;

/**
 * Repository of the email domains that must log in through SSO.
 *
 * @api
 */
interface DomainRepositoryInterface
{
    /**
     * Save the domain.
     *
     * @param DomainInterface $domain
     * @throws CouldNotSaveException
     */
    public function save(DomainInterface $domain): DomainInterface;

    /**
     * Get the domain by ID.
     *
     * @param int $domainId
     * @throws NoSuchEntityException
     */
    public function getById(int $domainId): DomainInterface;

    /**
     * Get the verified domain by name.
     *
     * The repository normalizes the name before the lookup. Only an exact match is valid. The repository does not
     * try a parent domain. A domain whose ownership is not verified does not match, so SSO does not use it.
     *
     * @param string $domain
     * @throws NoSuchEntityException When no verified domain has the name
     * @throws LocalizedException
     */
    public function getByDomain(string $domain): DomainInterface;

    /**
     * Get the verified domain of an email address.
     *
     * If a domain matches, the admin user must log in through the provider of the domain. This is also true when the
     * provider is inactive. A domain whose ownership is not verified does not match.
     *
     * @param string $email
     * @throws NoSuchEntityException When no verified domain matches
     * @throws LocalizedException
     */
    public function getByEmail(string $email): DomainInterface;

    /**
     * Get the domains that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): DomainSearchResultsInterface;

    /**
     * Delete the domain.
     *
     * @param DomainInterface $domain
     * @throws CouldNotDeleteException
     */
    public function delete(DomainInterface $domain): bool;

    /**
     * Delete the domain by ID.
     *
     * @param int $domainId
     * @throws CouldNotDeleteException
     * @throws NoSuchEntityException
     */
    public function deleteById(int $domainId): bool;
}

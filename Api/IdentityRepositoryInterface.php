<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentitySearchResultsInterface;

/**
 * Repository of the links between SAML NameIDs and admin users.
 *
 * @api
 */
interface IdentityRepositoryInterface
{
    /**
     * Save the identity.
     *
     * @param IdentityInterface $identity
     * @throws CouldNotSaveException
     */
    public function save(IdentityInterface $identity): IdentityInterface;

    /**
     * Get the identity by ID.
     *
     * @param int $identityId
     * @throws NoSuchEntityException
     */
    public function getById(int $identityId): IdentityInterface;

    /**
     * Get the identity by provider and NameID.
     *
     * The NameID comparison is exact and case-sensitive.
     *
     * @param int $providerId
     * @param string $nameId
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function getByProviderAndNameId(int $providerId, string $nameId): IdentityInterface;

    /**
     * Get the identity by provider and admin user.
     *
     * @param int $providerId
     * @param int $adminUserId
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function getByProviderAndAdminUser(int $providerId, int $adminUserId): IdentityInterface;

    /**
     * Get the identities that match the search criteria.
     *
     * @param SearchCriteriaInterface $searchCriteria
     */
    public function getList(SearchCriteriaInterface $searchCriteria): IdentitySearchResultsInterface;

    /**
     * Delete the identity.
     *
     * @param IdentityInterface $identity
     * @throws CouldNotDeleteException
     */
    public function delete(IdentityInterface $identity): bool;

    /**
     * Delete the identity by ID.
     *
     * @param int $identityId
     * @throws CouldNotDeleteException
     * @throws NoSuchEntityException
     */
    public function deleteById(int $identityId): bool;
}

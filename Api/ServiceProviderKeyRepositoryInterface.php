<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;

/**
 * Repository of the service provider key pairs.
 *
 * @api
 */
interface ServiceProviderKeyRepositoryInterface
{
    /**
     * Save the service provider key.
     *
     * @param ServiceProviderKeyInterface $serviceProviderKey
     * @throws CouldNotSaveException
     */
    public function save(ServiceProviderKeyInterface $serviceProviderKey): ServiceProviderKeyInterface;

    /**
     * Get the service provider key by ID.
     *
     * @param int $keyId
     * @throws NoSuchEntityException
     */
    public function getById(int $keyId): ServiceProviderKeyInterface;

    /**
     * Get the keys that the module uses for decryption, newest first.
     *
     * During a key rollover, the list contains the new key and the old key. This lets the module decrypt a response
     * that the IdP encrypted with one of the two keys.
     *
     * @return ServiceProviderKeyInterface[]
     */
    public function getActiveList(): array;

    /**
     * Get the active keys whose certificate has not expired, newest first.
     *
     * The module signs requests only with these keys, because an identity provider can refuse a signature with an
     * expired certificate. An expired key can still decrypt a response, thus getActiveList() keeps it.
     *
     * @return ServiceProviderKeyInterface[]
     */
    public function getSigningList(): array;

    /**
     * Delete the service provider key.
     *
     * @param ServiceProviderKeyInterface $serviceProviderKey
     * @throws CouldNotDeleteException
     */
    public function delete(ServiceProviderKeyInterface $serviceProviderKey): bool;

    /**
     * Delete the service provider key by ID.
     *
     * @param int $keyId
     * @throws CouldNotDeleteException
     * @throws NoSuchEntityException
     */
    public function deleteById(int $keyId): bool;
}

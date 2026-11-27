<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;

/**
 * Repository of the SAML AuthnRequests that wait for a response.
 *
 * @api
 */
interface AuthnRequestRepositoryInterface
{
    /**
     * Save a new AuthnRequest.
     *
     * @param AuthnRequestInterface $request
     * @throws CouldNotSaveException
     */
    public function save(AuthnRequestInterface $request): AuthnRequestInterface;

    /**
     * Get an AuthnRequest that is not expired, without accepting it.
     *
     * @param string $requestId
     * @throws NoSuchEntityException
     */
    public function get(string $requestId): AuthnRequestInterface;

    /**
     * Get an AuthnRequest that is not expired, and delete it.
     *
     * The deletion prevents a second use of the request.
     *
     * @param string $requestId
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function consume(string $requestId): AuthnRequestInterface;

    /**
     * Delete the expired AuthnRequests.
     *
     * @return int The number of deleted requests
     * @throws LocalizedException
     */
    public function deleteExpired(): int;
}

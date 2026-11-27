<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * Registry of the used SAML assertions.
 *
 * The registry prevents a second use of an assertion.
 *
 * @api
 */
interface AssertionRegistryInterface
{
    /**
     * Record an accepted assertion.
     *
     * Call this method after you decrypt and fully validate the assertion.
     *
     * @param int $providerId
     * @param string $assertionId
     * @param string $expiresAt The expiry time in UTC, in the format Y-m-d H:i:s
     * @return bool True if the method recorded the assertion. False if this is a second use of the assertion.
     * @throws LocalizedException
     */
    public function register(int $providerId, string $assertionId, string $expiresAt): bool;

    /**
     * Delete the expired assertions.
     *
     * @return int The number of deleted assertions
     * @throws LocalizedException
     */
    public function deleteExpired(): int;
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;

/**
 * Cron job that deletes the expired AuthnRequests.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CleanExpiredAuthnRequests
{
    /**
     * @param AuthnRequestRepositoryInterface $authnRequestRepository
     */
    public function __construct(
        private readonly AuthnRequestRepositoryInterface $authnRequestRepository
    ) {
    }

    /**
     * Delete the expired AuthnRequests.
     *
     * @throws LocalizedException
     */
    public function execute(): void
    {
        $this->authnRequestRepository->deleteExpired();
    }
}

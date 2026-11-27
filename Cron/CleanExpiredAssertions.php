<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\AssertionRegistryInterface;

/**
 * Cron job that deletes the expired assertions.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CleanExpiredAssertions
{
    /**
     * @param AssertionRegistryInterface $assertionRegistry
     */
    public function __construct(
        private readonly AssertionRegistryInterface $assertionRegistry
    ) {
    }

    /**
     * Delete the expired assertions.
     *
     * @throws LocalizedException
     */
    public function execute(): void
    {
        $this->assertionRegistry->deleteExpired();
    }
}

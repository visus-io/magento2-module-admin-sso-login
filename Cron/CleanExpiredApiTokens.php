<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;

/**
 * Cron job that deletes the records of the expired API tokens of single sign-on accounts.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class CleanExpiredApiTokens
{
    /**
     * @param ApiTokenResource $apiTokenResource
     */
    public function __construct(
        private readonly ApiTokenResource $apiTokenResource
    ) {
    }

    /**
     * Delete the records of the expired tokens.
     *
     * @throws LocalizedException
     */
    public function execute(): void
    {
        $this->apiTokenResource->deleteExpired();
    }
}

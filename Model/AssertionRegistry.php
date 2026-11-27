<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Visus\AdminSsoLogin\Api\AssertionRegistryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Assertion as AssertionResource;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class AssertionRegistry implements AssertionRegistryInterface
{
    /**
     * @param AssertionResource $resource
     */
    public function __construct(
        private readonly AssertionResource $resource
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function register(int $providerId, string $assertionId, string $expiresAt): bool
    {
        return $this->resource->register($providerId, $assertionId, $expiresAt);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function deleteExpired(): int
    {
        return $this->resource->deleteExpired();
    }
}

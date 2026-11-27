<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Exception;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\AuthnRequest as AuthnRequestResource;

/**
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class AuthnRequestRepository implements AuthnRequestRepositoryInterface
{
    /**
     * @param AuthnRequestResource $resource
     * @param AuthnRequestFactory $authnRequestFactory
     */
    public function __construct(
        private readonly AuthnRequestResource $resource,
        private readonly AuthnRequestFactory $authnRequestFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function save(AuthnRequestInterface $request): AuthnRequestInterface
    {
        /** @noinspection PhpConditionAlreadyCheckedInspection */
        if (!$request instanceof AuthnRequest) {
            throw new CouldNotSaveException(__('The SSO request must be an instance of %1.', AuthnRequest::class));
        }

        try {
            $this->resource->save($request);
        } catch (Exception $exception) {
            throw new CouldNotSaveException(__($exception->getMessage()), $exception);
        }

        return $request;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function get(string $requestId): AuthnRequestInterface
    {
        $request = $this->authnRequestFactory->create();
        $this->resource->load($request, $requestId);
        $expiresAt = (string)$request->getExpiresAt();
        if ($request->getId() === null || $expiresAt === '' || strtotime($expiresAt . ' UTC') <= time()) {
            throw new NoSuchEntityException(__('The SSO request does not exist or has expired.'));
        }

        return $request;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function consume(string $requestId): AuthnRequestInterface
    {
        $request = $this->authnRequestFactory->create();
        if (!$this->resource->consume($request, $requestId)) {
            throw new NoSuchEntityException(__('The SSO request does not exist or has expired.'));
        }

        return $request;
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

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentityInterfaceFactory;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;

/**
 * Links an admin user to a provider, as a first SSO login does.
 */
readonly class Identity implements RevertibleDataFixtureInterface
{
    private const array DEFAULT_DATA = [
        IdentityInterface::NAME_ID => 'name-id-%uniqid%',
        IdentityInterface::EMAIL => null,
        IdentityInterface::ATTRIBUTES => [],
    ];

    /**
     * @param IdentityInterfaceFactory $identityFactory
     * @param IdentityRepositoryInterface $identityRepository
     * @param ProcessorInterface $dataProcessor
     */
    public function __construct(
        private IdentityInterfaceFactory $identityFactory,
        private IdentityRepositoryInterface $identityRepository,
        private ProcessorInterface $dataProcessor
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function apply(array $data = []): ?DataObject
    {
        $data = $this->dataProcessor->process($this, array_merge(self::DEFAULT_DATA, $data));
        /** @var IdentityInterface&DataObject $identity */
        $identity = $this->identityFactory->create();
        $identity->setProviderId((int)$data[IdentityInterface::PROVIDER_ID])
            ->setAdminUserId((int)$data[IdentityInterface::ADMIN_USER_ID])
            ->setNameId((string)$data[IdentityInterface::NAME_ID])
            ->setEmail($data[IdentityInterface::EMAIL] === null ? null : (string)$data[IdentityInterface::EMAIL])
            ->setAttributes($data[IdentityInterface::ATTRIBUTES]);

        return $this->identityRepository->save($identity);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(DataObject $data): void
    {
        try {
            $this->identityRepository->deleteById((int)$data->getData(IdentityInterface::IDENTITY_ID));
        } catch (NoSuchEntityException) {
            // The test, or the deletion of its provider or its user, removed it.
        }
    }
}

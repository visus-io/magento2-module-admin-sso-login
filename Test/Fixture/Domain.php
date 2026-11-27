<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\DomainInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;

/**
 * Saves an email domain of a provider.
 *
 * The domain is verified by default, so SSO uses it. Pass "is_verified" => false for a domain whose ownership is not
 * verified.
 *
 * The default domain is unique, so it gives no admin user to SSO. A test of a backend controller must not give a domain
 * of the test admin (admin@example.com). The fixtures apply before the test admin logs in, and SSO then refuses the
 * login.
 */
readonly class Domain implements RevertibleDataFixtureInterface
{
    private const array DEFAULT_DATA = [
        DomainInterface::DOMAIN => 'domain%uniqid%.test',
        DomainInterface::IS_VERIFIED => true,
    ];

    /**
     * @param DomainInterfaceFactory $domainFactory
     * @param DomainRepositoryInterface $domainRepository
     * @param ProcessorInterface $dataProcessor
     * @param DomainResource $domainResource
     */
    public function __construct(
        private DomainInterfaceFactory $domainFactory,
        private DomainRepositoryInterface $domainRepository,
        private ProcessorInterface $dataProcessor,
        private DomainResource $domainResource
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function apply(array $data = []): ?DataObject
    {
        $data = $this->dataProcessor->process($this, array_merge(self::DEFAULT_DATA, $data));
        /** @var DomainInterface&DataObject $domain */
        $domain = $this->domainFactory->create();
        $domain->setDomain((string)$data[DomainInterface::DOMAIN])
            ->setProviderId((int)$data[DomainInterface::PROVIDER_ID]);

        $this->domainRepository->save($domain);
        if ($data[DomainInterface::IS_VERIFIED]) {
            $this->domainResource->markVerified(
                (int)$domain->getDomainId(),
                (string)$domain->getDomain(),
                (string)$domain->getVerificationKey()
            );
        }

        return $this->domainRepository->getById((int)$domain->getDomainId());
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(DataObject $data): void
    {
        try {
            $this->domainRepository->deleteById((int)$data->getData(DomainInterface::DOMAIN_ID));
        } catch (NoSuchEntityException) {
            // The test or the deletion of its provider removed it.
        }
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterfaceFactory;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;

/**
 * Saves a valid, active identity provider.
 *
 * The name and the IdP URLs come from the code, and the IdP certificate is new, if the data does not give them. A null
 * IdP detail saves a draft without that detail.
 */
readonly class Provider implements RevertibleDataFixtureInterface
{
    private const array DEFAULT_DATA = [
        ProviderInterface::CODE => 'idp%uniqid%',
        ProviderInterface::IS_ACTIVE => true,
        ProviderInterface::AUTO_PROVISION => false,
        ProviderInterface::DEFAULT_ROLE_ID => null,
        ProviderInterface::NAME_ID_FORMAT => null,
        ProviderInterface::SETTINGS => [],
    ];

    /**
     * @param ProviderInterfaceFactory $providerFactory
     * @param ProviderRepositoryInterface $providerRepository
     * @param ProcessorInterface $dataProcessor
     */
    public function __construct(
        private ProviderInterfaceFactory $providerFactory,
        private ProviderRepositoryInterface $providerRepository,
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
        $code = (string)$data[ProviderInterface::CODE];
        $data += [
            ProviderInterface::NAME => ucfirst($code),
            ProviderInterface::IDP_ENTITY_ID => 'https://' . $code . '.example.com/entity',
            ProviderInterface::IDP_SSO_URL => 'https://' . $code . '.example.com/sso',
            ProviderInterface::IDP_X509_CERT => KeyPair::create()[0],
        ];
        $roleId = $data[ProviderInterface::DEFAULT_ROLE_ID];
        /** @var ProviderInterface&DataObject $provider */
        $provider = $this->providerFactory->create();
        $provider->setCode($code)
            ->setName((string)$data[ProviderInterface::NAME])
            ->setIsActive((bool)$data[ProviderInterface::IS_ACTIVE])
            ->setIdpEntityId($data[ProviderInterface::IDP_ENTITY_ID])
            ->setIdpSsoUrl($data[ProviderInterface::IDP_SSO_URL])
            ->setIdpX509Cert($data[ProviderInterface::IDP_X509_CERT])
            ->setNameIdFormat($data[ProviderInterface::NAME_ID_FORMAT])
            ->setAutoProvision((bool)$data[ProviderInterface::AUTO_PROVISION])
            ->setDefaultRoleId($roleId === null ? null : (int)$roleId)
            ->setSettings($data[ProviderInterface::SETTINGS]);

        return $this->providerRepository->save($provider);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(DataObject $data): void
    {
        try {
            $this->providerRepository->deleteById((int)$data->getData(ProviderInterface::PROVIDER_ID));
        } catch (NoSuchEntityException) {
            // The test deleted it.
        }
    }
}

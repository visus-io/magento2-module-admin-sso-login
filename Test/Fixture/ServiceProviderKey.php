<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterfaceFactory;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Saves a service provider key with a new RSA key pair, as the generator makes.
 *
 * An expires_in value of the data, in seconds from now, replaces the expiry of the certificate. The key keeps its
 * certificate. A negative value expires the key.
 */
readonly class ServiceProviderKey implements RevertibleDataFixtureInterface
{
    private const string EXPIRES_IN = 'expires_in';

    private const array DEFAULT_DATA = [
        ServiceProviderKeyInterface::IS_ACTIVE => true,
        self::EXPIRES_IN => null,
    ];

    /**
     * @param ServiceProviderKeyInterfaceFactory $keyFactory
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private ServiceProviderKeyInterfaceFactory $keyFactory,
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function apply(array $data = []): ?DataObject
    {
        $data = array_merge(self::DEFAULT_DATA, $data);

        // An RSA key fits the default RSA signature algorithm of a provider.
        [$certificate, $privateKey] = KeyPair::create('sp.example.com');
        /** @var ServiceProviderKeyInterface&DataObject $key */
        $key = $this->keyRepository->save(
            $this->keyFactory->create()
                ->setX509Cert($certificate)
                ->setPrivateKey($privateKey)
                ->setIsActive((bool)$data[ServiceProviderKeyInterface::IS_ACTIVE])
        );

        if ($data[self::EXPIRES_IN] !== null) {
            $expiresAt = gmdate('Y-m-d H:i:s', time() + (int)$data[self::EXPIRES_IN]);
            $connection = $this->resourceConnection->getConnection();
            $connection->update(
                $this->resourceConnection->getTableName('visus_admin_sso_sp_key'),
                [ServiceProviderKeyInterface::EXPIRES_AT => $expiresAt],
                ['key_id = ?' => (int)$key->getKeyId()]
            );
            $key->setData(ServiceProviderKeyInterface::EXPIRES_AT, $expiresAt);
        }

        return $key;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function revert(DataObject $data): void
    {
        try {
            $this->keyRepository->deleteById((int)$data->getData(ServiceProviderKeyInterface::KEY_ID));
        } catch (NoSuchEntityException) {
            // The test deleted it.
        }
    }
}

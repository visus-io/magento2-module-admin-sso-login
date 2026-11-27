<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterfaceFactory;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\Generator;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyManager;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyPairValidator;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\SigningGuard;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\StatusWarning;

class KeyManagerTest extends TestCase
{
    /**
     * @var ServiceProviderKeyRepositoryInterface&MockObject
     */
    private ServiceProviderKeyRepositoryInterface&MockObject $keyRepository;

    public function testTurningOffTheLastSigningKeySavesNothing(): void
    {
        $key = $this->createKey(1);
        $manager = $this->createManager([$key], true);
        $this->keyRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);

        $manager->setActive([$key], false);
    }

    public function testTurningOnSkipsTheGuardAndReportsEachFailure(): void
    {
        $saved = $this->createKey(1);
        $refused = $this->createKey(2);
        $manager = $this->createManager([], true);
        $this->keyRepository->expects($this->never())->method('getSigningList');
        $failure = new CouldNotSaveException(__('Refused.'));
        $this->keyRepository->expects($this->exactly(2))->method('save')->willReturnCallback(
            static fn (ServiceProviderKeyInterface $key) => $key === $refused ? throw $failure : $key
        );

        $this->assertSame([2 => $failure], $manager->setActive([$saved, $refused], true));
    }

    public function testDeletingTheLastSigningKeyDeletesNothing(): void
    {
        $key = $this->createKey(1);
        $manager = $this->createManager([$key], true);
        $this->keyRepository->expects($this->never())->method('delete');

        $this->expectException(LocalizedException::class);

        $manager->delete([$key]);
    }

    public function testDeletingAKeyThatAnotherKeyReplacesIsAllowed(): void
    {
        $key = $this->createKey(1);
        $manager = $this->createManager([$key, $this->createKey(2)], true);
        $this->keyRepository->expects($this->once())->method('delete')->with($key)->willReturn(true);

        $this->assertSame([], $manager->delete([$key]));
    }

    public function testImportOfAnInvalidPairSavesNothing(): void
    {
        $manager = $this->createManager([], false);
        $this->keyRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);

        $manager->import('not a certificate', 'not a key', true);
    }

    /**
     * Create a key with an ID.
     *
     * @param int $keyId
     * @return ServiceProviderKeyInterface&Stub
     */
    private function createKey(int $keyId): ServiceProviderKeyInterface&Stub
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $key->method('getKeyId')->willReturn($keyId);
        $key->method('setIsActive')->willReturnSelf();

        return $key;
    }

    /**
     * Create the manager with the keys that can sign, and one provider.
     *
     * @param ServiceProviderKeyInterface[] $signingKeys
     * @param bool $providerSigns True if the provider signs its requests
     */
    private function createManager(array $signingKeys, bool $providerSigns): KeyManager
    {
        $this->keyRepository = $this->createMock(ServiceProviderKeyRepositoryInterface::class);
        $this->keyRepository->method('getSigningList')->willReturn($signingKeys);

        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getName')->willReturn('Okta');
        $provider->method('getSettings')->willReturn([Settings::SIGN_AUTHN_REQUEST => $providerSigns]);

        $results = $this->createStub(ProviderSearchResultsInterface::class);
        $results->method('getItems')->willReturn([$provider]);

        $providerRepository = $this->createStub(ProviderRepositoryInterface::class);
        $providerRepository->method('getList')->willReturn($results);

        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteria::class));

        $keyFactory = $this->createStub(ServiceProviderKeyInterfaceFactory::class);

        return new KeyManager(
            $this->keyRepository,
            $keyFactory,
            new KeyPairValidator(),
            new Generator($keyFactory, $this->createStub(UrlInterface::class)),
            new SigningGuard($this->keyRepository, $providerRepository, $searchCriteriaBuilder, new Settings()),
            new StatusWarning($this->keyRepository)
        );
    }
}

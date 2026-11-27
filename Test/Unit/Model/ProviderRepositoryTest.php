<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Model\Provider;
use Visus\AdminSsoLogin\Model\ProviderFactory;
use Visus\AdminSsoLogin\Model\ProviderRepository;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\Collection as DomainCollection;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory as DomainCollectionFactory;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider as ProviderResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Provider\Validator;

class ProviderRepositoryTest extends TestCase
{
    /**
     * @var ProviderResource&Stub|ProviderResource&MockObject
     */
    private ProviderResource $resource;

    /**
     * @var ProviderFactory&Stub
     */
    private Stub $providerFactory;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $collectionFactory;

    /**
     * @var ProviderSearchResultsInterfaceFactory&Stub
     */
    private Stub $searchResultsFactory;

    /**
     * @var CollectionProcessorInterface&Stub
     */
    private Stub $collectionProcessor;

    /**
     * @var Validator&Stub
     */
    private Stub $validator;

    /**
     * @var DomainCollection&Stub|DomainCollection&MockObject
     */
    private DomainCollection $domainCollection;

    /**
     * @var int The number of domains that the domain collection finds
     */
    private int $domainCount = 0;

    /**
     * @var string|null The IdP certificates of the provider
     */
    private ?string $certificate = 'PEM';

    /**
     * @var Provider&Stub|Provider&MockObject
     */
    private Provider $provider;

    /**
     * @var DomainCollectionFactory&Stub
     */
    private Stub $domainCollectionFactory;

    /**
     * @var ProviderRepository|null
     */
    private ?ProviderRepository $repository = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(ProviderResource::class);
        $this->providerFactory = $this->createStub(ProviderFactory::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->searchResultsFactory = $this->createStub(ProviderSearchResultsInterfaceFactory::class);
        $this->collectionProcessor = $this->createStub(CollectionProcessorInterface::class);
        $this->provider = $this->withProviderDefaults($this->createStub(Provider::class));
        // A test can replace the provider with a mock, so look it up on each call.
        $this->providerFactory->method('create')->willReturnCallback(fn (): Provider => $this->provider);
        $this->validator = $this->createStub(Validator::class);
        $this->validator->method('validate')->willReturn([]);
        $this->domainCollection = $this->withDomainCollectionDefaults($this->createStub(DomainCollection::class));

        $this->domainCollectionFactory = $this->createStub(DomainCollectionFactory::class);
        $this->domainCollectionFactory->method('create')->willReturnCallback(
            fn (): DomainCollection => $this->domainCollection
        );
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ProviderRepository
     */
    private function repository(): ProviderRepository
    {
        return $this->repository ??= new ProviderRepository(
            $this->resource,
            $this->providerFactory,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->collectionProcessor,
            $this->validator,
            $this->domainCollectionFactory,
            new Settings()
        );
    }

    /**
     * Give the provider, a stub or a mock, the IdP certificate of the test.
     *
     * @param Stub $provider
     * @return Stub
     */
    private function withProviderDefaults(Stub $provider): Stub
    {
        $provider->method('getIdpX509Cert')->willReturnCallback(fn (): ?string => $this->certificate);

        return $provider;
    }

    /**
     * Give the domain collection, a stub or a mock, the domain count of the test.
     *
     * @param Stub $domainCollection
     * @return Stub
     */
    private function withDomainCollectionDefaults(Stub $domainCollection): Stub
    {
        $domainCollection->method('addFieldToFilter')->willReturnSelf();
        $domainCollection->method('getSize')->willReturnCallback(fn (): int => $this->domainCount);

        return $domainCollection;
    }

    public function testGetByIdReturnsLoadedProvider(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->resource->expects($this->once())->method('load')->with($this->provider, 5);
        $this->provider->method('getId')->willReturn('5');

        $this->assertSame($this->provider, $this->repository()->getById(5));
    }

    public function testGetByIdThrowsWhenProviderIsMissing(): void
    {
        $this->provider->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getById(5);
    }

    public function testGetByCodeLoadsByCodeColumn(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->resource->expects($this->once())->method('load')->with($this->provider, 'okta', 'code');
        $this->provider->method('getId')->willReturn('5');

        $this->assertSame($this->provider, $this->repository()->getByCode('okta'));
    }

    public function testGetByCodeThrowsWhenProviderIsMissing(): void
    {
        $this->provider->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getByCode('okta');
    }

    /**
     * @return array<string,array{string,class-string}>
     */
    public static function writeProvider(): array
    {
        return [
            'save' => ['save', CouldNotSaveException::class],
            'delete' => ['delete', CouldNotDeleteException::class],
        ];
    }

    /**
     * @param string $method
     * @param class-string $exception
     */
    #[DataProvider('writeProvider')]
    public function testWriteRejectsOtherImplementations(string $method, string $exception): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->resource->expects($this->never())->method($method);

        $this->expectException($exception);

        $this->repository()->$method($this->createStub(ProviderInterface::class));
    }

    /**
     * @param string $method
     * @param class-string $exception
     */
    #[DataProvider('writeProvider')]
    public function testWriteWrapsResourceException(string $method, string $exception): void
    {
        $this->resource->method($method)->willThrowException(new RuntimeException('db down'));

        $this->expectException($exception);
        $this->expectExceptionMessage('db down');

        $this->repository()->$method($this->provider);
    }

    public function testSaveRejectsInvalidProvider(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn([__('First problem.'), __('Second problem.')]);
        $repository = new ProviderRepository(
            $this->resource,
            $this->providerFactory,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->collectionProcessor,
            $validator,
            $this->createStub(DomainCollectionFactory::class),
            new Settings()
        );
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('First problem. Second problem.');

        $repository->save($this->provider);
    }

    public function testSaveAcceptsDraftWithoutCertificate(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->certificate = null;
        $this->resource->expects($this->once())->method('save')->with($this->provider);

        $this->assertSame($this->provider, $this->repository()->save($this->provider));
    }

    public function testSaveStoresNormalizedSettings(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->provider = $this->withProviderDefaults($this->createMock(Provider::class));
        $this->provider->method('getSettings')->willReturn(['sign_authn_request' => '1', 'unknown' => true]);
        $this->provider->expects($this->once())->method('setSettings')->with($this->callback(
            static fn (array $settings): bool => $settings['sign_authn_request'] === true
                && $settings['want_assertions_signed'] === true
                && !array_key_exists('unknown', $settings)
        ))->willReturnSelf();
        $this->resource->expects($this->once())->method('save')->with($this->provider);

        $this->assertSame($this->provider, $this->repository()->save($this->provider));
    }

    public function testSaveExplainsDuplicateCode(): void
    {
        $this->provider->method('getCode')->willReturn('okta');
        $this->resource->method('save')->willThrowException(new AlreadyExistsException(__('Unique constraint')));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('An SSO provider with the "okta" code already exists.');

        $this->repository()->save($this->provider);
    }

    public function testDeleteRefusesProviderThatHasDomains(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->domainCollection = $this->withDomainCollectionDefaults($this->createMock(DomainCollection::class));
        $this->provider->method('getProviderId')->willReturn(5);
        $this->provider->method('getCode')->willReturn('okta');
        $this->domainCollection->expects($this->once())->method('addFieldToFilter')->with('provider_id', 5);
        $this->domainCount = 2;
        $this->resource->expects($this->never())->method('delete');

        $this->expectException(CouldNotDeleteException::class);
        $this->expectExceptionMessage('The "okta" SSO provider has 2 domain(s).');

        $this->repository()->delete($this->provider);
    }

    public function testDeleteByIdDeletesLoadedProvider(): void
    {
        $this->resource = $this->createMock(ProviderResource::class);
        $this->provider->method('getId')->willReturn('5');
        $this->resource->expects($this->once())->method('delete')->with($this->provider);

        $this->assertTrue($this->repository()->deleteById(5));
    }
}

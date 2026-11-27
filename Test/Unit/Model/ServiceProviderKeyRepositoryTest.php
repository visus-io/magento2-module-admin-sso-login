<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as ServiceProviderKeyResource;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\CollectionFactory;
use Visus\AdminSsoLogin\Model\ServiceProviderKey;
use Visus\AdminSsoLogin\Model\ServiceProviderKeyFactory;
use Visus\AdminSsoLogin\Model\ServiceProviderKeyRepository;

class ServiceProviderKeyRepositoryTest extends TestCase
{
    /**
     * @var ServiceProviderKeyResource&Stub|ServiceProviderKeyResource&MockObject
     */
    private ServiceProviderKeyResource $resource;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $collectionFactory;

    /**
     * @var ServiceProviderKey&Stub
     */
    private Stub $serviceProviderKey;

    /**
     * @var ServiceProviderKeyRepository|null
     */
    private ?ServiceProviderKeyRepository $repository = null;

    /**
     * @var ServiceProviderKeyFactory&Stub
     */
    private Stub $serviceProviderKeyFactory;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(ServiceProviderKeyResource::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->serviceProviderKey = $this->createStub(ServiceProviderKey::class);

        $this->serviceProviderKeyFactory = $this->createStub(ServiceProviderKeyFactory::class);
        $this->serviceProviderKeyFactory->method('create')->willReturn($this->serviceProviderKey);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ServiceProviderKeyRepository
     */
    private function repository(): ServiceProviderKeyRepository
    {
        return $this->repository ??= new ServiceProviderKeyRepository(
            $this->resource,
            $this->serviceProviderKeyFactory,
            $this->collectionFactory
        );
    }

    public function testGetByIdReturnsLoadedKey(): void
    {
        $this->resource = $this->createMock(ServiceProviderKeyResource::class);
        $this->resource->expects($this->once())->method('load')->with($this->serviceProviderKey, 2);
        $this->serviceProviderKey->method('getId')->willReturn('2');

        $this->assertSame($this->serviceProviderKey, $this->repository()->getById(2));
    }

    public function testGetByIdThrowsWhenKeyIsMissing(): void
    {
        $this->serviceProviderKey->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getById(2);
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
        $this->resource = $this->createMock(ServiceProviderKeyResource::class);
        $this->resource->expects($this->never())->method($method);

        $this->expectException($exception);

        $this->repository()->$method($this->createStub(ServiceProviderKeyInterface::class));
    }

    /**
     * @param string $method
     * @param class-string $exception
     */
    #[DataProvider('writeProvider')]
    public function testWriteWrapsResourceException(string $method, string $exception): void
    {
        $this->serviceProviderKey->method('getExpiresAt')->willReturn('2029-10-16 00:00:00');
        $this->resource->method($method)->willThrowException(new RuntimeException('db down'));

        $this->expectException($exception);
        $this->expectExceptionMessage('db down');

        $this->repository()->$method($this->serviceProviderKey);
    }

    public function testSaveRejectsKeyWithoutExpiry(): void
    {
        $this->resource = $this->createMock(ServiceProviderKeyResource::class);
        $this->serviceProviderKey->method('getExpiresAt')->willReturn(null);
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('The SSO service provider key must have a certificate that the module can read.');

        $this->repository()->save($this->serviceProviderKey);
    }

    public function testDeleteByIdDeletesLoadedKey(): void
    {
        $this->resource = $this->createMock(ServiceProviderKeyResource::class);
        $this->serviceProviderKey->method('getId')->willReturn('2');
        $this->resource->expects($this->once())->method('delete')->with($this->serviceProviderKey);

        $this->assertTrue($this->repository()->deleteById(2));
    }
}

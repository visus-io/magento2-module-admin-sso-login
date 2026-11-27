<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentitySearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Model\Identity;
use Visus\AdminSsoLogin\Model\IdentityFactory;
use Visus\AdminSsoLogin\Model\IdentityRepository;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity\CollectionFactory;
use Visus\AdminSsoLogin\Service\Identity\NameIdHasher;

class IdentityRepositoryTest extends TestCase
{
    /**
     * @var IdentityResource&Stub|IdentityResource&MockObject
     */
    private IdentityResource $resource;

    /**
     * @var IdentityFactory&Stub
     */
    private Stub $identityFactory;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $collectionFactory;

    /**
     * @var IdentitySearchResultsInterfaceFactory&Stub
     */
    private Stub $searchResultsFactory;

    /**
     * @var CollectionProcessorInterface&Stub
     */
    private Stub $collectionProcessor;

    /**
     * @var Identity&Stub
     */
    private Stub $identity;

    /**
     * @var IdentityRepository|null
     */
    private ?IdentityRepository $repository = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(IdentityResource::class);
        $this->identityFactory = $this->createStub(IdentityFactory::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->searchResultsFactory = $this->createStub(IdentitySearchResultsInterfaceFactory::class);
        $this->collectionProcessor = $this->createStub(CollectionProcessorInterface::class);
        $this->identity = $this->createStub(Identity::class);
        $this->identityFactory->method('create')->willReturn($this->identity);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return IdentityRepository
     */
    private function repository(): IdentityRepository
    {
        return $this->repository ??= new IdentityRepository(
            $this->resource,
            $this->identityFactory,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->collectionProcessor,
            new NameIdHasher()
        );
    }

    public function testGetByIdThrowsWhenIdentityIsMissing(): void
    {
        $this->identity->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getById(7);
    }

    public function testGetByProviderAndNameIdLooksUpByHash(): void
    {
        $this->resource = $this->createMock(IdentityResource::class);
        $nameId = 'User@Example.com';
        $this->resource->expects($this->once())
            ->method('getIdByProviderAndNameIdHash')
            ->with(3, hash('sha256', $nameId))
            ->willReturn(7);
        $this->resource->expects($this->once())->method('load')->with($this->identity, 7);
        $this->identity->method('getId')->willReturn('7');

        $this->assertSame($this->identity, $this->repository()->getByProviderAndNameId(3, $nameId));
    }

    public function testGetByProviderAndNameIdThrowsWhenNotLinked(): void
    {
        $this->resource = $this->createMock(IdentityResource::class);
        $this->resource->method('getIdByProviderAndNameIdHash')->willReturn(null);
        $this->resource->expects($this->never())->method('load');

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getByProviderAndNameId(3, 'user@example.com');
    }

    public function testGetByProviderAndAdminUserReturnsLinkedIdentity(): void
    {
        $this->resource = $this->createMock(IdentityResource::class);
        $this->resource->expects($this->once())
            ->method('getIdByProviderAndAdminUser')
            ->with(3, 12)
            ->willReturn(7);
        $this->resource->expects($this->once())->method('load')->with($this->identity, 7);
        $this->identity->method('getId')->willReturn('7');

        $this->assertSame($this->identity, $this->repository()->getByProviderAndAdminUser(3, 12));
    }

    public function testGetByProviderAndAdminUserThrowsWhenNotLinked(): void
    {
        $this->resource->method('getIdByProviderAndAdminUser')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getByProviderAndAdminUser(3, 12);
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
        $this->resource = $this->createMock(IdentityResource::class);
        $this->resource->expects($this->never())->method($method);

        $this->expectException($exception);

        $this->repository()->$method($this->createStub(IdentityInterface::class));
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

        $this->repository()->$method($this->identity);
    }
}

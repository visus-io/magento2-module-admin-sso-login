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
use ReflectionClass;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\DomainSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Model\Domain;
use Visus\AdminSsoLogin\Model\DomainFactory;
use Visus\AdminSsoLogin\Model\DomainRepository;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;

class DomainRepositoryTest extends TestCase
{
    /**
     * @var DomainResource&Stub|DomainResource&MockObject
     */
    private DomainResource $resource;

    /**
     * @var DomainFactory&Stub
     */
    private Stub $domainFactory;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $collectionFactory;

    /**
     * @var DomainSearchResultsInterfaceFactory&Stub
     */
    private Stub $searchResultsFactory;

    /**
     * @var CollectionProcessorInterface&Stub
     */
    private Stub $collectionProcessor;

    /**
     * @var Domain&Stub
     */
    private Stub $domain;

    /**
     * @var DomainRepository|null
     */
    private ?DomainRepository $repository = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(DomainResource::class);
        $this->domainFactory = $this->createStub(DomainFactory::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->searchResultsFactory = $this->createStub(DomainSearchResultsInterfaceFactory::class);
        $this->collectionProcessor = $this->createStub(CollectionProcessorInterface::class);
        $this->domain = $this->createStub(Domain::class);
        $this->domainFactory->method('create')->willReturn($this->domain);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return DomainRepository
     */
    private function repository(): DomainRepository
    {
        return $this->repository ??= new DomainRepository(
            $this->resource,
            $this->domainFactory,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->collectionProcessor,
            new DomainNormalizer()
        );
    }

    public function testGetByIdReturnsLoadedDomain(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->expects($this->once())->method('load')->with($this->domain, 4);
        $this->domain->method('getId')->willReturn('4');

        $this->assertSame($this->domain, $this->repository()->getById(4));
    }

    public function testGetByIdThrowsWhenDomainIsMissing(): void
    {
        $this->domain->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getById(4);
    }

    public function testGetByDomainReturnsMatch(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->expects($this->once())
            ->method('getIdByDomain')
            ->with('example.com')
            ->willReturn(4);
        $this->resource->expects($this->once())->method('load')->with($this->domain, 4);
        $this->domain->method('getId')->willReturn('4');
        $this->domain->method('isVerified')->willReturn(true);

        $this->assertSame($this->domain, $this->repository()->getByDomain('example.com'));
    }

    public function testGetByDomainThrowsWhenNotVerified(): void
    {
        $this->resource->method('getIdByDomain')->willReturn(4);
        $this->domain->method('getId')->willReturn('4');
        $this->domain->method('getDomain')->willReturn('example.com');
        $this->domain->method('isVerified')->willReturn(false);

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('The "example.com" domain is not verified.');

        $this->repository()->getByDomain('example.com');
    }

    public function testGetByDomainThrowsWhenNotAssigned(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->method('getIdByDomain')->willReturn(null);
        $this->resource->expects($this->never())->method('load');

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('The "example.com" domain is not assigned to an SSO provider.');

        $this->repository()->getByDomain('@Example.com');
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function emailProvider(): array
    {
        return [
            'normalized domain' => ['Some.One@EU.Example.COM', 'eu.example.com'],
            'text after the last at sign' => ['"a@b"@example.com', 'example.com'],
        ];
    }

    /**
     * @param string $email
     * @param string $domain
     */
    #[DataProvider('emailProvider')]
    public function testGetByEmailLooksUpDomainOfEmail(string $email, string $domain): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->expects($this->once())
            ->method('getIdByDomain')
            ->with($domain)
            ->willReturn(4);
        $this->domain->method('getId')->willReturn('4');
        $this->domain->method('isVerified')->willReturn(true);

        $this->assertSame($this->domain, $this->repository()->getByEmail($email));
    }

    /**
     * @return array<string,array{string}>
     */
    public static function emailWithoutDomainProvider(): array
    {
        return [
            'no at sign' => ['example.com'],
            'empty domain' => ['user@'],
        ];
    }

    /**
     * @param string $email
     */
    #[DataProvider('emailWithoutDomainProvider')]
    public function testGetByEmailThrowsWhenEmailHasNoDomain(string $email): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->expects($this->never())->method('getIdByDomain');

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getByEmail($email);
    }

    public function testGetByEmailThrowsWhenDomainIsNotAssigned(): void
    {
        $this->resource->method('getIdByDomain')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->getByEmail('user@example.com');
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
        $this->resource = $this->createMock(DomainResource::class);
        $this->resource->expects($this->never())->method($method);

        $this->expectException($exception);

        $this->repository()->$method($this->createStub(DomainInterface::class));
    }

    /**
     * @param string $method
     * @param class-string $exception
     */
    #[DataProvider('writeProvider')]
    public function testWriteWrapsResourceException(string $method, string $exception): void
    {
        $this->domain->method('getDomain')->willReturn('example.com');
        $this->domain->method('getProviderId')->willReturn(1);
        $this->resource->method($method)->willThrowException(new RuntimeException('db down'));

        $this->expectException($exception);
        $this->expectExceptionMessage('db down');

        $this->repository()->$method($this->domain);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function invalidDomainProvider(): array
    {
        return [
            'empty' => [''],
            'single label' => ['localhost'],
            'email address' => ['user@example.com'],
            'space' => ['exa mple.com'],
            'leading hyphen' => ['-example.com'],
            'empty label' => ['example..com'],
            'underscore' => ['a_b.com'],
            'label over 63 characters' => [str_repeat('a', 64) . '.com'],
        ];
    }

    #[DataProvider('invalidDomainProvider')]
    public function testSaveRejectsInvalidDomain(string $value): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->domain->method('getDomain')->willReturn($value);
        $this->domain->method('getProviderId')->willReturn(1);
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('is not a valid email domain');

        $this->repository()->save($this->domain);
    }

    public function testSaveRejectsDomainWithoutProvider(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->domain->method('getDomain')->willReturn('example.com');
        $this->domain->method('getProviderId')->willReturn(null);
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('Select the SSO provider of the domain.');

        $this->repository()->save($this->domain);
    }

    public function testSaveStoresValidDomain(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->domain->method('getDomain')->willReturn('mail.xn--bcher-kva.example');
        $this->domain->method('getProviderId')->willReturn(1);
        $this->resource->expects($this->once())->method('save')->with($this->domain);

        $this->assertSame($this->domain, $this->repository()->save($this->domain));
    }

    public function testSaveNormalizesDomainBeforeValidation(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $domain = (new ReflectionClass(Domain::class))->newInstanceWithoutConstructor();
        $domain->setProviderId(1)->setDomain(' @Example.COM. ');
        $this->resource->expects($this->once())->method('save')->with($domain);

        $this->repository()->save($domain);

        $this->assertSame('example.com', $domain->getDomain());
    }

    public function testSaveReportsDomainAlreadyAssigned(): void
    {
        $this->domain->method('getDomain')->willReturn('example.com');
        $this->domain->method('getProviderId')->willReturn(1);
        $this->resource->method('save')
            ->willThrowException(new AlreadyExistsException(__('Unique constraint violation found')));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('The "example.com" domain already has an SSO provider.');

        $this->repository()->save($this->domain);
    }

    public function testDeleteByIdDeletesLoadedDomain(): void
    {
        $this->resource = $this->createMock(DomainResource::class);
        $this->domain->method('getId')->willReturn('4');
        $this->resource->expects($this->once())->method('delete')->with($this->domain);

        $this->assertTrue($this->repository()->deleteById(4));
    }
}

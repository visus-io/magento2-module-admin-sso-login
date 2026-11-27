<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogSearchResultsInterfaceFactory;
use Visus\AdminSsoLogin\Model\LoginLog;
use Visus\AdminSsoLogin\Model\LoginLogRepository;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog as LoginLogResource;
use Visus\AdminSsoLogin\Model\ResourceModel\LoginLog\CollectionFactory;

class LoginLogRepositoryTest extends TestCase
{
    /**
     * @var LoginLogResource&Stub|LoginLogResource&MockObject
     */
    private LoginLogResource $resource;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $collectionFactory;

    /**
     * @var LoginLogSearchResultsInterfaceFactory&Stub
     */
    private Stub $searchResultsFactory;

    /**
     * @var CollectionProcessorInterface&Stub
     */
    private Stub $collectionProcessor;

    /**
     * @var LoginLog&Stub
     */
    private Stub $loginLog;

    /**
     * @var LoginLogRepository|null
     */
    private ?LoginLogRepository $repository = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(LoginLogResource::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->searchResultsFactory = $this->createStub(LoginLogSearchResultsInterfaceFactory::class);
        $this->collectionProcessor = $this->createStub(CollectionProcessorInterface::class);
        $this->loginLog = $this->createStub(LoginLog::class);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return LoginLogRepository
     */
    private function repository(): LoginLogRepository
    {
        return $this->repository ??= new LoginLogRepository(
            $this->resource,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->collectionProcessor
        );
    }

    public function testSaveReturnsSavedEntry(): void
    {
        $this->resource = $this->createMock(LoginLogResource::class);
        $this->resource->expects($this->once())->method('save')->with($this->loginLog);

        $this->assertSame($this->loginLog, $this->repository()->save($this->loginLog));
    }

    public function testSaveRejectsOtherImplementations(): void
    {
        $this->resource = $this->createMock(LoginLogResource::class);
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);

        $this->repository()->save($this->createStub(LoginLogInterface::class));
    }

    public function testSaveWrapsResourceException(): void
    {
        $this->resource->method('save')->willThrowException(new RuntimeException('db down'));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('db down');

        $this->repository()->save($this->loginLog);
    }
}

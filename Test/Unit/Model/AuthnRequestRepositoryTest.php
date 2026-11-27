<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Model\AuthnRequest;
use Visus\AdminSsoLogin\Model\AuthnRequestFactory;
use Visus\AdminSsoLogin\Model\AuthnRequestRepository;
use Visus\AdminSsoLogin\Model\ResourceModel\AuthnRequest as AuthnRequestResource;

class AuthnRequestRepositoryTest extends TestCase
{
    /**
     * @var AuthnRequestResource&Stub|AuthnRequestResource&MockObject
     */
    private AuthnRequestResource $resource;

    /**
     * @var AuthnRequest&Stub
     */
    private Stub $request;

    /**
     * @var AuthnRequestRepository|null
     */
    private ?AuthnRequestRepository $repository = null;

    /**
     * @var AuthnRequestFactory&Stub
     */
    private Stub $authnRequestFactory;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createStub(AuthnRequestResource::class);
        $this->request = $this->createStub(AuthnRequest::class);

        $this->authnRequestFactory = $this->createStub(AuthnRequestFactory::class);
        $this->authnRequestFactory->method('create')->willReturn($this->request);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return AuthnRequestRepository
     */
    private function repository(): AuthnRequestRepository
    {
        return $this->repository ??= new AuthnRequestRepository($this->resource, $this->authnRequestFactory);
    }

    public function testConsumeReturnsRequestWhenResourceConsumesIt(): void
    {
        $this->resource = $this->createMock(AuthnRequestResource::class);
        $this->resource->expects($this->once())
            ->method('consume')
            ->with($this->request, '_abc123')
            ->willReturn(true);

        $this->assertSame($this->request, $this->repository()->consume('_abc123'));
    }

    public function testConsumeThrowsWhenNothingWasConsumed(): void
    {
        $this->resource->method('consume')->willReturn(false);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->consume('_abc123');
    }

    public function testGetReturnsRequestThatIsNotExpired(): void
    {
        $this->resource = $this->createMock(AuthnRequestResource::class);
        $this->request->method('getId')->willReturn('_abc123');
        $this->request->method('getExpiresAt')->willReturn(gmdate('Y-m-d H:i:s', time() + 60));
        $this->resource->expects($this->once())->method('load')->with($this->request, '_abc123');
        $this->resource->expects($this->never())->method('consume');

        $this->assertSame($this->request, $this->repository()->get('_abc123'));
    }

    public function testGetThrowsForExpiredRequest(): void
    {
        $this->request->method('getId')->willReturn('_abc123');
        $this->request->method('getExpiresAt')->willReturn(gmdate('Y-m-d H:i:s', time() - 1));

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->get('_abc123');
    }

    public function testGetThrowsForUnknownRequest(): void
    {
        $this->request->method('getId')->willReturn(null);

        $this->expectException(NoSuchEntityException::class);

        $this->repository()->get('_abc123');
    }

    public function testSaveRejectsOtherImplementations(): void
    {
        $this->resource = $this->createMock(AuthnRequestResource::class);
        $this->resource->expects($this->never())->method('save');

        $this->expectException(CouldNotSaveException::class);

        $this->repository()->save($this->createStub(AuthnRequestInterface::class));
    }

    public function testSaveWrapsResourceException(): void
    {
        $this->resource->method('save')->willThrowException(new RuntimeException('db down'));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessage('db down');

        $this->repository()->save($this->request);
    }
}

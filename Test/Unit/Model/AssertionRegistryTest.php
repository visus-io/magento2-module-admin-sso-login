<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\AssertionRegistry;
use Visus\AdminSsoLogin\Model\ResourceModel\Assertion as AssertionResource;

class AssertionRegistryTest extends TestCase
{
    /**
     * @var AssertionResource&MockObject
     */
    private MockObject $resource;

    /**
     * @var AssertionRegistry
     */
    private AssertionRegistry $registry;

    #[\Override]
    protected function setUp(): void
    {
        $this->resource = $this->createMock(AssertionResource::class);

        $this->registry = new AssertionRegistry($this->resource);
    }

    /**
     * @return array<string,array{bool}>
     */
    public static function registerProvider(): array
    {
        return [
            'recorded' => [true],
            'already consumed' => [false],
        ];
    }

    /**
     * @param bool $recorded True if the resource records the assertion, false for a second use of the assertion
     */
    #[DataProvider('registerProvider')]
    public function testRegisterReportsWhetherResourceRecordedAssertion(bool $recorded): void
    {
        $this->resource->expects($this->once())
            ->method('register')
            ->with(3, '_assertion123', '2026-10-11 12:05:00')
            ->willReturn($recorded);

        $this->assertSame($recorded, $this->registry->register(3, '_assertion123', '2026-10-11 12:05:00'));
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Provider;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\Collection;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Model\Source\ProviderOptions;

class ProviderOptionsTest extends TestCase
{
    /**
     * @var CollectionFactory&Stub|CollectionFactory&MockObject
     */
    private CollectionFactory $collectionFactory;

    /**
     * @var ProviderOptions|null
     */
    private ?ProviderOptions $source = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ProviderOptions
     */
    private function source(): ProviderOptions
    {
        return $this->source ??= new ProviderOptions($this->collectionFactory);
    }

    public function testToOptionArrayReturnsProvidersSortedByName(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('setOrder')->with('name', 'ASC');
        $collection->method('getItems')->willReturn([
            $this->createProvider(7, 'Entra ID'),
            $this->createProvider(3, 'Okta'),
        ]);
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->assertSame(
            [['value' => 7, 'label' => 'Entra ID'], ['value' => 3, 'label' => 'Okta']],
            $this->source()->toOptionArray()
        );
    }

    public function testToOptionArrayLoadsProvidersOnce(): void
    {
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn([]);
        $this->collectionFactory->expects($this->once())->method('create')->willReturn($collection);

        $this->source()->toOptionArray();
        $this->assertSame([], $this->source()->toOptionArray());
    }

    /**
     * Create a provider mock.
     *
     * @param int $providerId
     * @param string $name
     * @return Provider&Stub
     */
    private function createProvider(int $providerId, string $name): Stub
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('getProviderId')->willReturn($providerId);
        $provider->method('getName')->willReturn($name);

        return $provider;
    }
}

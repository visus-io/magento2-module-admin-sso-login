<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\StatusWarning;

class StatusWarningTest extends TestCase
{
    /**
     * @return array<string,array{int,int,string|null}>
     */
    public static function warningProvider(): array
    {
        return [
            'no active key' => [
                0,
                0,
                'No service provider key is active. The providers cannot sign requests or decrypt assertions.',
            ],
            'every active key has expired' => [
                2,
                0,
                'Every active service provider key has expired. The providers cannot sign requests.',
            ],
            'a key can sign' => [2, 1, null],
        ];
    }

    /**
     * @param int $active
     * @param int $signing
     * @param string|null $expectedStart The start of the warning, or null for no warning
     */
    #[DataProvider('warningProvider')]
    public function testGet(int $active, int $signing, ?string $expectedStart): void
    {
        $warning = $this->createWarning($active, $signing)->get();

        if ($expectedStart === null) {
            $this->assertNull($warning);
        } else {
            $this->assertStringStartsWith($expectedStart, (string)$warning);
        }
    }

    /**
     * Create the warning for a number of active keys, of which a number can sign.
     *
     * @param int $active
     * @param int $signing
     */
    private function createWarning(int $active, int $signing): StatusWarning
    {
        $key = $this->createStub(ServiceProviderKeyInterface::class);
        $keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getActiveList')->willReturn(array_fill(0, $active, $key));
        $keyRepository->method('getSigningList')->willReturn(array_fill(0, $signing, $key));

        return new StatusWarning($keyRepository);
    }
}

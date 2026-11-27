<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Config\Backend\ChangeLogLifetime;

class ChangeLogLifetimeTest extends TestCase
{
    /**
     * @return array<string,array{string,string}>
     */
    public static function allowedProvider(): array
    {
        return [
            'keep with no time limit' => ['0', '0'],
            'minimum' => ['90', '90'],
            'longer' => [' 365 ', '365'],
        ];
    }

    /**
     * @param string $value
     * @param string $saved
     */
    #[DataProvider('allowedProvider')]
    public function testAllowedLifetimeIsSaved(string $value, string $saved): void
    {
        $model = $this->createModel($value);

        $model->beforeSave();

        $this->assertSame($saved, $model->getValue());
    }

    /**
     * @return array<string,array{string}>
     */
    public static function refusedProvider(): array
    {
        return [
            'one day' => ['1'],
            'just under the minimum' => ['89'],
            'negative' => ['-5'],
            'not a number' => ['abc'],
            'empty' => [''],
        ];
    }

    /**
     * @param string $value
     */
    #[DataProvider('refusedProvider')]
    public function testShortOrInvalidLifetimeIsRefused(string $value): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('or at least 90 days');

        $this->createModel($value)->beforeSave();
    }

    /**
     * @param string $value
     */
    private function createModel(string $value): ChangeLogLifetime
    {
        /** @var ChangeLogLifetime $model */
        $model = new ObjectManager($this)->getObject(ChangeLogLifetime::class);
        $model->setValue($value);

        return $model;
    }
}

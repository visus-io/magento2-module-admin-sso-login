<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Config\Backend\EmailList;

class EmailListTest extends TestCase
{
    /**
     * @return array<string,array{string,string}>
     */
    public static function allowedProvider(): array
    {
        return [
            'empty' => ['', ''],
            'blank' => ['  ', ''],
            'one' => [' ops@example.com ', 'ops@example.com'],
            'several' => [
                "ops@example.com,security@example.com;\nops@example.com",
                'ops@example.com, security@example.com',
            ],
        ];
    }

    /**
     * @param string $value
     * @param string $saved
     */
    #[DataProvider('allowedProvider')]
    public function testValidListIsSaved(string $value, string $saved): void
    {
        $model = $this->createModel($value);

        $model->beforeSave();

        $this->assertSame($saved, $model->getValue());
    }

    public function testInvalidAddressIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('"not-an-email" is not a valid email address.');

        $this->createModel('ops@example.com, not-an-email')->beforeSave();
    }

    /**
     * @param string $value
     */
    private function createModel(string $value): EmailList
    {
        /** @var EmailList $model */
        $model = new ObjectManager($this)->getObject(EmailList::class);
        $model->setValue($value);

        return $model;
    }
}

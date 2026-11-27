<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Framework\View\Element\UiComponentFactory;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\ProviderLog\SettingsDiff;
use Visus\AdminSsoLogin\Ui\Component\Listing\Column\ProviderLogValue;

class ProviderLogValueTest extends TestCase
{
    public function testBothColumnsShowTheChangedSettingsKeysOfTheOriginalValues(): void
    {
        $dataSource = ['data' => ['items' => [
            ['field' => 'settings', 'old_value' => '{"a":1,"b":2}', 'new_value' => '{"a":1,"b":3}'],
            ['field' => 'idp_sso_url', 'old_value' => 'https://old', 'new_value' => 'https://new'],
        ]]];

        $dataSource = $this->createColumn('old_value')->prepareDataSource($dataSource);
        $dataSource = $this->createColumn('new_value')->prepareDataSource($dataSource);

        $items = $dataSource['data']['items'];
        $this->assertSame('b: 2', $items[0]['old_value']);
        $this->assertSame('b: 3', $items[0]['new_value']);
        $this->assertSame('https://old', $items[1]['old_value']);
        $this->assertSame('https://new', $items[1]['new_value']);
    }

    public function testKeepsTheSettingsWhenNothingCanBeReduced(): void
    {
        $dataSource = ['data' => ['items' => [
            ['field' => 'settings', 'old_value' => 'not json', 'new_value' => '{"a":1}'],
        ]]];

        $dataSource = $this->createColumn('new_value')->prepareDataSource($dataSource);

        $this->assertSame('{"a":1}', $dataSource['data']['items'][0]['new_value']);
    }

    /**
     * Create the column of a value.
     *
     * @param string $name
     */
    private function createColumn(string $name): ProviderLogValue
    {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getProcessor')->willReturn($this->createStub(Processor::class));

        return new ProviderLogValue(
            $context,
            $this->createStub(UiComponentFactory::class),
            new SettingsDiff(),
            [],
            ['name' => $name]
        );
    }
}

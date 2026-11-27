<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\AuditTriggers as DomainAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers as ProviderAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers as SpKeyAuditTriggers;
use Visus\AdminSsoLogin\Model\Source\DomainLogAction;
use Visus\AdminSsoLogin\Model\Source\DomainLogField;
use Visus\AdminSsoLogin\Model\Source\LoginStatus;
use Visus\AdminSsoLogin\Model\Source\ProviderLogAction;
use Visus\AdminSsoLogin\Model\Source\ProviderLogField;
use Visus\AdminSsoLogin\Model\Source\ServiceProviderKeyLogAction;
use Visus\AdminSsoLogin\Model\Source\ServiceProviderKeyLogField;

/**
 * Unit tests of the option sources of the log grid filters.
 */
class LogOptionsTest extends TestCase
{
    /**
     * @return array<string,array{OptionSourceInterface,string[],string[]}>
     */
    public static function fixedSourceProvider(): array
    {
        $actions = [['insert', 'update', 'delete'], ['Insert', 'Update', 'Delete']];

        return [
            'login status' => [new LoginStatus(), ['success', 'failure'], ['Success', 'Failure']],
            'provider log action' => [new ProviderLogAction(), ...$actions],
            'domain log action' => [new DomainLogAction(), ...$actions],
            'SP key log action' => [new ServiceProviderKeyLogAction(), ...$actions],
        ];
    }

    /**
     * @param OptionSourceInterface $source
     * @param string[] $values
     * @param string[] $labels
     */
    #[DataProvider('fixedSourceProvider')]
    public function testToOptionArrayReturnsEachOption(
        OptionSourceInterface $source,
        array $values,
        array $labels
    ): void {
        $options = $source->toOptionArray();

        $this->assertSame($values, array_column($options, 'value'));
        $this->assertSame($labels, array_map('strval', array_column($options, 'label')));
    }

    /**
     * @return array<string,array{OptionSourceInterface,string[]}>
     */
    public static function fieldSourceProvider(): array
    {
        return [
            'provider log field' => [new ProviderLogField(), ProviderAuditTriggers::AUDITED_COLUMNS],
            'domain log field' => [new DomainLogField(), DomainAuditTriggers::AUDITED_COLUMNS],
            'SP key log field' => [new ServiceProviderKeyLogField(), SpKeyAuditTriggers::AUDITED_COLUMNS],
        ];
    }

    /**
     * @param OptionSourceInterface $source
     * @param string[] $columns
     */
    #[DataProvider('fieldSourceProvider')]
    public function testToOptionArrayGivesEachAuditedColumnAReadableLabel(
        OptionSourceInterface $source,
        array $columns
    ): void {
        $options = $source->toOptionArray();

        $this->assertSame($columns, array_column($options, 'value'));

        foreach ($options as $option) {
            $this->assertNotSame($option['value'], (string)$option['label']);
        }
    }
}

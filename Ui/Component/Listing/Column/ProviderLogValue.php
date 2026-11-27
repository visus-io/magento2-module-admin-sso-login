<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderLogInterface;
use Visus\AdminSsoLogin\Service\ProviderLog\SettingsDiff;

/**
 * Old or new value of a provider change log entry: the settings show only the keys that changed.
 *
 * Only the grid shows the reduced settings. The export keeps the full values. The old value column and the new value
 * column both compare the two original values. Thus each column keeps a copy of the two values before it replaces its
 * value.
 */
class ProviderLogValue extends Column
{
    private const string ORIGINAL_PREFIX = 'visus_original_';

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param SettingsDiff $settingsDiff
     * @param array<string,mixed> $components
     * @param array<string,mixed> $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly SettingsDiff $settingsDiff,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritDoc
     *
     * @param array<string,mixed> $dataSource
     * @return array<string,mixed>
     */
    #[\Override]
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $name = (string)$this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            if (($item[ProviderLogInterface::FIELD] ?? null) !== ProviderInterface::SETTINGS) {
                continue;
            }

            $values = [];
            foreach ([ProviderLogInterface::OLD_VALUE, ProviderLogInterface::NEW_VALUE] as $key) {
                $original = self::ORIGINAL_PREFIX . $key;
                if (!array_key_exists($original, $item)) {
                    $item[$original] = $item[$key] ?? null;
                }

                $values[] = $item[$original];
            }

            $diff = $this->settingsDiff->diff(...$values);
            if ($diff !== null) {
                $item[$name] = $name === ProviderLogInterface::OLD_VALUE ? $diff['old'] : $diff['new'];
            }
        }

        return $dataSource;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderLogInterface;

readonly class ProviderLogAction implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return [
            ['value' => ProviderLogInterface::ACTION_INSERT, 'label' => __('Insert')],
            ['value' => ProviderLogInterface::ACTION_UPDATE, 'label' => __('Update')],
            ['value' => ProviderLogInterface::ACTION_DELETE, 'label' => __('Delete')],
        ];
    }
}

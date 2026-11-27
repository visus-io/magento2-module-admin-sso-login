<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyLogInterface;

readonly class ServiceProviderKeyLogAction implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return [
            ['value' => ServiceProviderKeyLogInterface::ACTION_INSERT, 'label' => __('Insert')],
            ['value' => ServiceProviderKeyLogInterface::ACTION_UPDATE, 'label' => __('Update')],
            ['value' => ServiceProviderKeyLogInterface::ACTION_DELETE, 'label' => __('Delete')],
        ];
    }
}

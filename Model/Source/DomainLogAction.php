<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\DomainLogInterface;

readonly class DomainLogAction implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return [
            ['value' => DomainLogInterface::ACTION_INSERT, 'label' => __('Insert')],
            ['value' => DomainLogInterface::ACTION_UPDATE, 'label' => __('Update')],
            ['value' => DomainLogInterface::ACTION_DELETE, 'label' => __('Delete')],
        ];
    }
}

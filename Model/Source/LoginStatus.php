<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;

readonly class LoginStatus implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return [
            ['value' => LoginLogInterface::STATUS_SUCCESS, 'label' => __('Success')],
            ['value' => LoginLogInterface::STATUS_FAILURE, 'label' => __('Failure')],
        ];
    }
}

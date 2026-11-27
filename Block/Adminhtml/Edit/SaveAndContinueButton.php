<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Button that saves an edit form and stays on it.
 */
readonly class SaveAndContinueButton implements ButtonProviderInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        return [
            'label' => __('Save and Continue Edit'),
            'class' => 'save',
            'data_attribute' => [
                'mage-init' => ['button' => ['event' => 'saveAndContinueEdit']],
            ],
            'sort_order' => 80,
        ];
    }
}

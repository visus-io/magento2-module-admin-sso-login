<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Button that returns from an edit form to the grid.
 */
readonly class BackButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     */
    public function __construct(
        private Context $context
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        return [
            'label' => __('Back'),
            'on_click' => sprintf("location.href = '%s';", $this->context->getUrlBuilder()->getUrl('*/*/')),
            'class' => 'back',
            'sort_order' => 10,
        ];
    }
}

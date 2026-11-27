<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Toolbar button that opens a modal of the form.
 *
 * The button is not there for an admin who may not use the modal.
 */
readonly class ModalButton implements ButtonProviderInterface
{
    /**
     * @param AuthorizationInterface $authorization
     * @param string $label The label, in English
     * @param string $modalName The full name of the modal component, such as "form_name.form_name.modal_name"
     * @param string $aclResource The ACL resource that the modal needs
     * @param string $class
     * @param int $sortOrder
     */
    public function __construct(
        private AuthorizationInterface $authorization,
        private string $label,
        private string $modalName,
        private string $aclResource,
        private string $class = 'secondary',
        private int $sortOrder = 30
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        if (!$this->authorization->isAllowed($this->aclResource)) {
            return [];
        }

        return [
            'label' => __($this->label),
            'class' => $this->class,
            'data_attribute' => [
                'mage-init' => [
                    'buttonAdapter' => [
                        'actions' => [
                            ['targetName' => $this->modalName, 'actionName' => 'toggleModal'],
                        ],
                    ],
                ],
            ],
            'on_click' => '',
            'sort_order' => $this->sortOrder,
        ];
    }
}

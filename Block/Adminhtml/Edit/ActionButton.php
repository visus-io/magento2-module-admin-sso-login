<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Toolbar button that opens a page, or that sends a POST request after a confirmation.
 *
 * The button is not there for an admin who may not use the action. An action that needs the identity of the admin asks
 * for it in the confirmation.
 */
readonly class ActionButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     * @param AuthorizationInterface $authorization
     * @param string $label The label, in English
     * @param string $route The route of the action
     * @param string $aclResource The ACL resource of the action
     * @param string|null $confirmMessage The question that the admin confirms, in English. With a question, the
     *     button sends a POST request. Without one, the button opens the page.
     * @param string $class
     * @param int $sortOrder
     * @param bool $isIdentityChecked True if the admin verifies their identity in the confirmation, which needs a
     *     question
     */
    public function __construct(
        private Context $context,
        private AuthorizationInterface $authorization,
        private string $label,
        private string $route,
        private string $aclResource,
        private ?string $confirmMessage = null,
        private string $class = 'primary',
        private int $sortOrder = 10,
        private bool $isIdentityChecked = false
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

        if ($this->confirmMessage !== null && $this->isIdentityChecked) {
            return [
                'label' => __($this->label),
                'class' => $this->class,
                'data_attribute' => [
                    'mage-init' => [
                        'Visus_AdminSsoLogin/js/identity-check-button' => [
                            'url' => $this->context->getUrlBuilder()->getUrl($this->route),
                            'title' => (string)__($this->label),
                            'message' => (string)__($this->confirmMessage),
                        ],
                    ],
                ],
                'on_click' => '',
                'sort_order' => $this->sortOrder,
            ];
        }

        $escaper = $this->context->getEscaper();
        $url = $escaper->escapeJs($this->context->getUrlBuilder()->getUrl($this->route));
        $onClick = $this->confirmMessage === null
            ? sprintf("location.href = '%s';", $url)
            : sprintf(
                "deleteConfirm('%s', '%s', {\"data\": {}})",
                $escaper->escapeJs($escaper->escapeHtml(__($this->confirmMessage))),
                $url
            );

        return [
            'label' => __($this->label),
            'class' => $this->class,
            'on_click' => $onClick,
            'sort_order' => $this->sortOrder,
        ];
    }
}

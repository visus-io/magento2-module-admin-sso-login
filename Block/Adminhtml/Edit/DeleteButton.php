<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Button that deletes the record of an edit form, after a confirmation.
 *
 * The button is not there for a new record, or for an admin who may not delete. The delete is a POST request. A delete
 * that needs the identity of the admin asks for it in the confirmation.
 */
readonly class DeleteButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     * @param AuthorizationInterface $authorization
     * @param string $idParam The request parameter that holds the record ID
     * @param string $aclResource The ACL resource of the delete action
     * @param string $confirmMessage The question that the admin confirms, in English
     * @param bool $isIdentityChecked True if the admin verifies their identity in the confirmation
     */
    public function __construct(
        private Context $context,
        private AuthorizationInterface $authorization,
        private string $idParam,
        private string $aclResource,
        private string $confirmMessage = 'Are you sure you want to delete this record?',
        private bool $isIdentityChecked = false
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        $id = (int)$this->context->getRequest()->getParam($this->idParam);
        if ($id <= 0 || !$this->authorization->isAllowed($this->aclResource)) {
            return [];
        }

        $escaper = $this->context->getEscaper();
        $url = $this->context->getUrlBuilder()->getUrl('*/*/delete', [$this->idParam => $id]);
        if ($this->isIdentityChecked) {
            return [
                'label' => __('Delete'),
                'class' => 'delete',
                'data_attribute' => [
                    'mage-init' => [
                        'Visus_AdminSsoLogin/js/identity-check-button' => [
                            'url' => $url,
                            'title' => (string)__('Delete'),
                            'message' => (string)__($this->confirmMessage),
                        ],
                    ],
                ],
                'on_click' => '',
                'sort_order' => 20,
            ];
        }

        return [
            'label' => __('Delete'),
            'class' => 'delete',
            'on_click' => sprintf(
                "deleteConfirm('%s', '%s', {\"data\": {}})",
                $escaper->escapeJs($escaper->escapeHtml(__($this->confirmMessage))),
                $escaper->escapeJs($url)
            ),
            'sort_order' => 20,
        ];
    }
}

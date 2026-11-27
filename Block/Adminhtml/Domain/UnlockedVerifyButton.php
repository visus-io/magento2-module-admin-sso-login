<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Domain;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Button that checks the ownership TXT record of the domain now, after the admin verifies their identity.
 *
 * The button is not there for a new domain, which has no verification record yet, or for an admin who may not save
 * domains. The VerifyButton virtual type also hides it on the domain that controls the SSO login of the admin.
 */
readonly class UnlockedVerifyButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     * @param AuthorizationInterface $authorization
     */
    public function __construct(
        private Context $context,
        private AuthorizationInterface $authorization
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        $id = (int)$this->context->getRequest()->getParam('domain_id');
        if ($id <= 0 || !$this->authorization->isAllowed('Visus_AdminSsoLogin::domain_save')) {
            return [];
        }

        return [
            'label' => __('Verify Now'),
            'class' => 'secondary',
            'data_attribute' => [
                'mage-init' => [
                    'Visus_AdminSsoLogin/js/identity-check-button' => [
                        'url' => $this->context->getUrlBuilder()->getUrl('*/*/verify', ['domain_id' => $id]),
                        'title' => (string)__('Verify Now'),
                        'message' => (string)__(
                            'Check the TXT record of this domain now? Unsaved changes in the form are lost.'
                        ),
                    ],
                ],
            ],
            'on_click' => '',
            'sort_order' => 30,
        ];
    }
}

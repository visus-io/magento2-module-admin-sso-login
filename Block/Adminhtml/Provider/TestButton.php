<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Provider;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\Test;

/**
 * Button that tests the provider: the admin logs in at the IdP in a popup, and the form shows what the IdP sent.
 *
 * The button is not there for a new provider, which the IdP does not know yet.
 */
readonly class TestButton implements ButtonProviderInterface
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
        $providerId = (int)$this->context->getRequest()->getParam('provider_id');
        if ($providerId <= 0 || !$this->authorization->isAllowed(Test::ADMIN_RESOURCE)) {
            return [];
        }

        return [
            'label' => __('Test Connection'),
            'class' => 'secondary',
            'data_attribute' => [
                'mage-init' => [
                    'Visus_AdminSsoLogin/js/provider/test-button' => [
                        'url' => $this->context->getUrlBuilder()->getUrl('*/*/test', ['provider_id' => $providerId]),
                        'providerId' => $providerId,
                    ],
                ],
            ],
            'on_click' => '',
            'sort_order' => 27,
        ];
    }
}

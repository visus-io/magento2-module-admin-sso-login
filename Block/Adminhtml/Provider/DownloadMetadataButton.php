<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Provider;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\DownloadMetadata;

/**
 * Button that downloads the service provider metadata of the provider.
 *
 * The button is not there for a new provider, which has no URLs yet.
 */
readonly class DownloadMetadataButton implements ButtonProviderInterface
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
        if ($providerId <= 0 || !$this->authorization->isAllowed(DownloadMetadata::ADMIN_RESOURCE)) {
            return [];
        }

        $url = $this->context->getUrlBuilder()->getUrl('*/*/downloadMetadata', ['provider_id' => $providerId]);

        return [
            'label' => __('Download SP Metadata'),
            'class' => 'secondary',
            'on_click' => sprintf("location.href = '%s';", $this->context->getEscaper()->escapeJs($url)),
            'sort_order' => 25,
        ];
    }
}

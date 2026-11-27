<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\SpKey;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\SpKey\DownloadCertificate;

/**
 * Button that downloads the certificate of the service provider key as a .cer file.
 *
 * The button is not there for a new key, which has no saved certificate yet.
 */
readonly class DownloadCertificateButton implements ButtonProviderInterface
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
        $keyId = (int)$this->context->getRequest()->getParam('key_id');
        if ($keyId <= 0 || !$this->authorization->isAllowed(DownloadCertificate::ADMIN_RESOURCE)) {
            return [];
        }

        $url = $this->context->getUrlBuilder()->getUrl('*/*/downloadCertificate', ['key_id' => $keyId]);

        return [
            'label' => __('Download Certificate'),
            'class' => 'secondary',
            'on_click' => sprintf("location.href = '%s';", $this->context->getEscaper()->escapeJs($url)),
            'sort_order' => 25,
        ];
    }
}

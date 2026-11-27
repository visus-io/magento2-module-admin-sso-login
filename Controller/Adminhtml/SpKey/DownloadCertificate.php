<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Downloads the certificate of a service provider key as a .cer file, for IdPs that take an upload.
 *
 * The file holds the certificate in PEM format, which IdPs accept as a .cer file. It never holds
 * the private key.
 */
class DownloadCertificate extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key';
    public const string CONTENT_TYPE = 'application/x-x509-ca-cert';

    /**
     * @param Context $context
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     */
    public function __construct(
        Context $context,
        private readonly ServiceProviderKeyRepositoryInterface $keyRepository
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Raw|Redirect
    {
        $keyId = (int)$this->getRequest()->getParam('key_id');
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        try {
            $key = $this->keyRepository->getById($keyId);
        } catch (NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect->setPath('*/*/');
        }

        $certificate = trim((string)$key->getX509Cert());
        if ($certificate === '') {
            $this->messageManager->addErrorMessage(__('This service provider key has no certificate.'));

            return $resultRedirect->setPath('*/*/');
        }

        /** @var Raw $resultRaw */
        $resultRaw = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $resultRaw->setHeader('Content-Type', self::CONTENT_TYPE, true)
            ->setHeader('Content-Disposition', sprintf('attachment; filename="sp-key-%d.cer"', $keyId), true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setContents($certificate . "\n");

        return $resultRaw;
    }
}

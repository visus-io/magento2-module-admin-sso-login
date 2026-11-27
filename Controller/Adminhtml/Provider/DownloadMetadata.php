<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Metadata\Writer;
use Visus\AdminSsoLogin\Service\Provider\SpMetadataBuilder;

/**
 * Downloads the service provider metadata of an identity provider, to set up the IdP.
 */
class DownloadMetadata extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider';
    public const string CONTENT_TYPE = 'application/samlmetadata+xml';

    /**
     * @param Context $context
     * @param ProviderRepositoryInterface $providerRepository
     * @param SpMetadataBuilder $metadataBuilder
     * @param Writer $writer
     */
    public function __construct(
        Context $context,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly SpMetadataBuilder $metadataBuilder,
        private readonly Writer $writer
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Raw|Redirect
    {
        $providerId = (int)$this->getRequest()->getParam('provider_id');
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        try {
            $provider = $this->providerRepository->getById($providerId);
        } catch (NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect->setPath('*/*/');
        }

        try {
            $xml = $this->writer->write($this->metadataBuilder->build($provider));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect->setPath('*/*/edit', ['provider_id' => $providerId]);
        }

        /** @var Raw $resultRaw */
        $resultRaw = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $resultRaw->setHeader('Content-Type', self::CONTENT_TYPE . '; charset=UTF-8', true)
            ->setHeader(
                'Content-Disposition',
                sprintf('attachment; filename="sp-metadata-%s.xml"', $provider->getCode()),
                true
            )
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setContents($xml);

        return $resultRaw;
    }
}

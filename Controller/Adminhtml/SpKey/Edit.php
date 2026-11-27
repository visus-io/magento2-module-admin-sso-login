<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Form of a service provider key.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_save';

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
    public function execute(): Page|Redirect
    {
        $keyId = (int)$this->getRequest()->getParam('key_id');
        $title = __('Add Existing Service Provider Key');
        if ($keyId) {
            try {
                $title = __('Service Provider Key %1', $this->keyRepository->getById($keyId)->getKeyId());
            } catch (NoSuchEntityException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());

                /** @var Redirect $resultRedirect */
                $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

                return $resultRedirect->setPath('*/*/');
            }
        }

        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu(SsoIndex::MENU_ID);
        $resultPage->getConfig()->getTitle()->prepend($title);

        return $resultPage;
    }
}

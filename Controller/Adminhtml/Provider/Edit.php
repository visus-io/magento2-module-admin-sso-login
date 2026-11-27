<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Form of an SSO identity provider.
 *
 * The form is read-only when the record controls the SSO login of the admin.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @param Context $context
     * @param ProviderRepositoryInterface $providerRepository
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly OwnSsoRecords $ownSsoRecords
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Page|Redirect
    {
        $providerId = (int)$this->getRequest()->getParam('provider_id');
        $title = __('New Identity Provider');
        if ($providerId) {
            try {
                $label = $this->providerRepository->getById($providerId)->getName();
                $title = __('Edit Identity Provider "%1"', $label);
                if ($this->ownSsoRecords->isLocked(OwnSsoRecords::PROVIDER, $providerId)) {
                    $title = __('View Identity Provider "%1"', $label);
                    $this->messageManager->addNoticeMessage(
                        __(
                            'This identity provider controls your own SSO login, so you can only view it. '
                            . 'Ask another admin user to change it.'
                        )
                    );
                }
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

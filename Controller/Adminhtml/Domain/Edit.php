<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Domain;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Form of an SSO domain.
 *
 * The form is read-only when the record controls the SSO login of the admin.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_save';

    /**
     * @param Context $context
     * @param DomainRepositoryInterface $domainRepository
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly DomainRepositoryInterface $domainRepository,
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
        $domainId = (int)$this->getRequest()->getParam('domain_id');
        $title = __('New Domain');
        if ($domainId) {
            try {
                $label = $this->domainRepository->getById($domainId)->getDomain();
                $title = __('Edit Domain "%1"', $label);
                if ($this->ownSsoRecords->isLocked(OwnSsoRecords::DOMAIN, $domainId)) {
                    $title = __('View Domain "%1"', $label);
                    $this->messageManager->addNoticeMessage(
                        __(
                            'This domain controls your own SSO login, so you can only view it. '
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

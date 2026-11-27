<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\DomainLog;

use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;

/**
 * Grid of the changes to the forced SSO domains.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_log';

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu(SsoIndex::MENU_ID);
        $resultPage->getConfig()->getTitle()->prepend(__('SSO Domain Change Log'));

        return $resultPage;
    }
}

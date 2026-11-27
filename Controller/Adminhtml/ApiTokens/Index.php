<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiTokens;

use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;

/**
 * Grid of the unexpired API tokens that admin users that single sign-on manages received after a re-authentication.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token_view';
    public const string ROUTE = 'visus_sso/apitokens/index';

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu(SsoIndex::MENU_ID);
        $resultPage->getConfig()->getTitle()->prepend(__('SSO API Tokens'));

        return $resultPage;
    }
}

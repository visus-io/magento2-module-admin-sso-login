<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\Page;

/**
 * API Tokens page of the logged in admin user that single sign-on manages.
 *
 * The user receives an admin API token here after they verify their identity again at their identity provider, sees
 * their unexpired tokens, and revokes them.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token';
    public const string ROUTE = 'visus_sso/apitoken/index';

    /**
     * Show the page.
     */
    #[\Override]
    public function execute(): Page
    {
        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->getConfig()->getTitle()->prepend(__('API Tokens'));

        return $page;
    }
}

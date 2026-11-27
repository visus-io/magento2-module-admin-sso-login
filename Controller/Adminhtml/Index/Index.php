<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Visus\AdminSsoLogin\Service\Navigation;

/**
 * Entry of the single sign-on menu: opens the first section the admin user may see.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sso';

    /**
     * Menu item that every single sign-on page highlights.
     */
    public const string MENU_ID = 'Visus_AdminSsoLogin::sso';

    /**
     * @param Context $context
     * @param Navigation $navigation
     */
    public function __construct(
        Context $context,
        private readonly Navigation $navigation
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Redirect
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        foreach ($this->navigation->getGroups() as $group) {
            foreach ($group['items'] as $item) {
                if ($this->_authorization->isAllowed($item['resource'])) {
                    return $resultRedirect->setPath($item['path'], $item['params']);
                }
            }
        }

        return $resultRedirect->setPath('adminhtml/dashboard');
    }
}

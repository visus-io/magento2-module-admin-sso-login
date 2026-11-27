<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Forward;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * Form of a service provider key that the admin brings.
 */
class NewAction extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Forward
    {
        /** @var Forward $resultForward */
        $resultForward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);

        return $resultForward->forward('edit');
    }
}

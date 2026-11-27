<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\CollectionFactory;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyManager;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Activate or deactivate the service provider keys that the admin selected in the grid.
 *
 * The admin verifies their identity first: the keys sign the requests to the identity providers and decrypt their
 * assertions.
 */
class MassStatus extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param KeyManager $keyManager
     * @param IdentityVerification $identityVerification
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly KeyManager $keyManager,
        private readonly IdentityVerification $identityVerification
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Redirect
    {
        $isActive = (bool)$this->getRequest()->getParam('status');
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $resultRedirect->setPath('*/*/');

        try {
            $this->identityVerification->verify($this->getRequest());
            $items = $this->filter->getCollection($this->collectionFactory->create())->getItems();
            $failures = $this->keyManager->setActive(array_values($items), $isActive);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect;
        }

        foreach ($failures as $failure) {
            $this->messageManager->addErrorMessage($failure->getMessage());
        }

        $updated = count($items) - count($failures);
        if ($updated) {
            $this->messageManager->addSuccessMessage(__('You updated %1 record(s).', $updated));
            $this->warnIfNoKeyIsActive();
        }

        return $resultRedirect;
    }

    /**
     * Warn the admin when the keys that remain cannot serve the providers.
     */
    private function warnIfNoKeyIsActive(): void
    {
        $warning = $this->keyManager->getStatusWarning();
        if ($warning !== null) {
            $this->messageManager->addWarningMessage($warning);
        }
    }
}

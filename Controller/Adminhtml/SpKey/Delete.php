<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyManager;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Delete a service provider key.
 *
 * The admin verifies their identity first: the keys sign the requests to the identity providers and decrypt their
 * assertions.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_delete';

    /**
     * @param Context $context
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param KeyManager $keyManager
     * @param IdentityVerification $identityVerification
     */
    public function __construct(
        Context $context,
        private readonly ServiceProviderKeyRepositoryInterface $keyRepository,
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
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $keyId = (int)$this->getRequest()->getParam('key_id');
        if (!$keyId) {
            $this->messageManager->addErrorMessage(__('We cannot find a service provider key to delete.'));

            return $resultRedirect->setPath('*/*/');
        }

        try {
            $this->identityVerification->verify($this->getRequest());
            $failures = $this->keyManager->delete([$this->keyRepository->getById($keyId)]);
            if ($failures) {
                throw reset($failures);
            }

            $this->messageManager->addSuccessMessage(__('You deleted the service provider key.'));
            $this->warnIfNoKeyIsActive();

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect->setPath('*/*/edit', ['key_id' => $keyId]);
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

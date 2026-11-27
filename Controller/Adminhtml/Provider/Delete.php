<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Delete an SSO identity provider.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * admin may not delete the provider that controls their own SSO login.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_delete';

    /**
     * @param Context $context
     * @param ProviderRepositoryInterface $providerRepository
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly IdentityVerification $identityVerification,
        private readonly OwnSsoRecords $ownSsoRecords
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
        $providerId = (int)$this->getRequest()->getParam('provider_id');
        if (!$providerId) {
            $this->messageManager->addErrorMessage(__('We cannot find an identity provider to delete.'));

            return $resultRedirect->setPath('*/*/');
        }

        try {
            $this->identityVerification->verify($this->getRequest());
            $provider = $this->providerRepository->getById($providerId);
            $this->ownSsoRecords->assertUnlocked(OwnSsoRecords::PROVIDER, $providerId, (string)$provider->getName());
            $this->providerRepository->delete($provider);
            $this->messageManager->addSuccessMessage(__('You deleted the identity provider.'));

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect->setPath('*/*/edit', ['provider_id' => $providerId]);
    }
}

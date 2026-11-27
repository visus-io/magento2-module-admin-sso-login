<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Enable or disable the SSO identity providers that the admin selected in the grid.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * update skips the provider that controls the SSO login of the admin.
 */
class MassStatus extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param ProviderRepositoryInterface $providerRepository
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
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
        $isActive = (bool)$this->getRequest()->getParam('status');
        $updated = 0;
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $resultRedirect->setPath('*/*/');

        try {
            $this->identityVerification->verify($this->getRequest());
            $items = $this->filter->getCollection($this->collectionFactory->create())->getItems();
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect;
        }

        foreach ($items as $provider) {
            try {
                $this->ownSsoRecords->assertUnlocked(
                    OwnSsoRecords::PROVIDER,
                    (int)$provider->getProviderId(),
                    (string)$provider->getName()
                );
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());

                continue;
            }

            try {
                $this->providerRepository->save($provider->setIsActive($isActive));
                $updated++;
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage(
                    __('The "%1" provider: %2', $provider->getCode(), $exception->getMessage())
                );
            }
        }

        if ($updated) {
            $this->messageManager->addSuccessMessage(__('You updated %1 record(s).', $updated));
        }

        return $resultRedirect;
    }
}

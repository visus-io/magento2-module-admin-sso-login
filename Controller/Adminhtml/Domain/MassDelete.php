<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Domain;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Delete the SSO domains that the admin selected in the grid.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * delete skips the domain that controls the SSO login of the admin.
 */
class MassDelete extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_delete';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param DomainRepositoryInterface $domainRepository
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly DomainRepositoryInterface $domainRepository,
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
        $deleted = 0;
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

        foreach ($items as $domain) {
            try {
                $this->ownSsoRecords->assertUnlocked(
                    OwnSsoRecords::DOMAIN,
                    (int)$domain->getDomainId(),
                    (string)$domain->getDomain()
                );
                $this->domainRepository->delete($domain);
                $deleted++;
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
            }
        }

        if ($deleted) {
            $this->messageManager->addSuccessMessage(__('You deleted %1 record(s).', $deleted));
        }

        return $resultRedirect;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Domain;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Delete an SSO domain.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * admin may not delete the domain that controls their own SSO login.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_delete';

    /**
     * @param Context $context
     * @param DomainRepositoryInterface $domainRepository
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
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
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $domainId = (int)$this->getRequest()->getParam('domain_id');
        if (!$domainId) {
            $this->messageManager->addErrorMessage(__('We cannot find a domain to delete.'));

            return $resultRedirect->setPath('*/*/');
        }

        try {
            $this->identityVerification->verify($this->getRequest());
            $domain = $this->domainRepository->getById($domainId);
            $this->ownSsoRecords->assertUnlocked(OwnSsoRecords::DOMAIN, $domainId, (string)$domain->getDomain());
            $this->domainRepository->delete($domain);
            $this->messageManager->addSuccessMessage(__('You deleted the domain.'));

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect->setPath('*/*/edit', ['domain_id' => $domainId]);
    }
}

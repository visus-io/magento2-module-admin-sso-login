<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Domain;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Service\Domain\OwnershipVerifier;
use Visus\AdminSsoLogin\Service\Domain\VerificationResult;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Check the ownership TXT record of an SSO domain now, instead of at the next run of the cron job.
 *
 * The admin verifies their identity first: a verified domain decides who must log in through which provider. The
 * admin may not check the domain that controls their own SSO login.
 */
class Verify extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_save';

    /**
     * @param Context $context
     * @param DomainRepositoryInterface $domainRepository
     * @param IdentityVerification $identityVerification
     * @param OwnershipVerifier $verifier
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly DomainRepositoryInterface $domainRepository,
        private readonly IdentityVerification $identityVerification,
        private readonly OwnershipVerifier $verifier,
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
        $domainId = (int)$this->getRequest()->getParam(DomainInterface::DOMAIN_ID);
        if (!$domainId) {
            $this->messageManager->addErrorMessage(__('We cannot find a domain to verify.'));

            return $resultRedirect->setPath('*/*/');
        }

        try {
            $this->identityVerification->verify($this->getRequest());
            $domain = $this->domainRepository->getById($domainId);
            $this->ownSsoRecords->assertUnlocked(OwnSsoRecords::DOMAIN, $domainId, (string)$domain->getDomain());
            $domainName = $domain->getDomain();
            match ($this->verifier->verify($domain)) {
                VerificationResult::Verified => $this->messageManager->addSuccessMessage(
                    __('The TXT record proves the ownership of the "%1" domain.', $domainName)
                ),
                VerificationResult::NotProven => $this->messageManager->addErrorMessage(
                    __(
                        'No TXT record of the "%1" domain has the verification value. Add the record, wait until'
                        . ' the DNS change spreads, then try again.',
                        $domainName
                    )
                ),
                VerificationResult::Inconclusive => $this->messageManager->addErrorMessage(
                    __(
                        'The DNS lookup of the "%1" domain could not be completed. Its verification status did not'
                        . ' change. Try again later.',
                        $domainName
                    )
                ),
            };
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect->setPath('*/*/edit', ['domain_id' => $domainId]);
    }
}

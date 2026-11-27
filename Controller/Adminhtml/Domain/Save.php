<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Domain;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\DomainInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Save an SSO domain from the form.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * admin may not change the domain that controls their own SSO login.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::domain_save';

    public const string DATA_PERSISTOR_KEY = 'visus_admin_sso_domain';

    /**
     * @param Context $context
     * @param DomainRepositoryInterface $domainRepository
     * @param DomainInterfaceFactory $domainFactory
     * @param DataPersistorInterface $dataPersistor
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly DomainRepositoryInterface $domainRepository,
        private readonly DomainInterfaceFactory $domainFactory,
        private readonly DataPersistorInterface $dataPersistor,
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
        $data = (array)$this->getRequest()->getPostValue();
        if (!$data) {
            return $resultRedirect->setPath('*/*/');
        }

        unset($data[IdentityVerification::PASSWORD_PARAM]);
        $domainId = (int)($data[DomainInterface::DOMAIN_ID] ?? 0);

        try {
            $this->identityVerification->verify($this->getRequest());
            $domain = $domainId ? $this->domainRepository->getById($domainId) : $this->domainFactory->create();
            if ($domainId) {
                $this->ownSsoRecords->assertUnlocked(OwnSsoRecords::DOMAIN, $domainId, (string)$domain->getDomain());
            }

            $domain->setDomain((string)($data[DomainInterface::DOMAIN] ?? ''))
                ->setProviderId((int)($data[DomainInterface::PROVIDER_ID] ?? 0));
            $this->domainRepository->save($domain);

            $this->messageManager->addSuccessMessage(__('You saved the domain.'));
            $this->dataPersistor->clear(self::DATA_PERSISTOR_KEY);

            if ($this->getRequest()->getParam('back')) {
                return $resultRedirect->setPath('*/*/edit', ['domain_id' => $domain->getDomainId()]);
            }

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        $this->dataPersistor->set(self::DATA_PERSISTOR_KEY, $data);

        return $domainId
            ? $resultRedirect->setPath('*/*/edit', ['domain_id' => $domainId])
            : $resultRedirect->setPath('*/*/new');
    }
}

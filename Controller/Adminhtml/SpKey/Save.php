<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyManager;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Save a service provider key from the form.
 *
 * A new key takes the certificate and the private key from the form. An existing key changes only its status:
 * the action ignores a posted certificate or private key.
 *
 * The admin verifies their identity first: the keys sign the requests to the identity providers and decrypt their
 * assertions.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_save';

    public const string DATA_PERSISTOR_KEY = 'visus_admin_sso_sp_key';

    /**
     * @param Context $context
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param KeyManager $keyManager
     * @param DataPersistorInterface $dataPersistor
     * @param IdentityVerification $identityVerification
     */
    public function __construct(
        Context $context,
        private readonly ServiceProviderKeyRepositoryInterface $keyRepository,
        private readonly KeyManager $keyManager,
        private readonly DataPersistorInterface $dataPersistor,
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
        $data = (array)$this->getRequest()->getPostValue();
        if (!$data) {
            return $resultRedirect->setPath('*/*/');
        }

        unset($data[IdentityVerification::PASSWORD_PARAM]);
        $keyId = (int)($data[ServiceProviderKeyInterface::KEY_ID] ?? 0);
        $isActive = (bool)($data[ServiceProviderKeyInterface::IS_ACTIVE] ?? false);

        try {
            $this->identityVerification->verify($this->getRequest());
            $key = $keyId ? $this->setActive($keyId, $isActive) : $this->keyManager->import(
                (string)($data[ServiceProviderKeyInterface::X509_CERT] ?? ''),
                (string)($data[ServiceProviderKeyInterface::PRIVATE_KEY] ?? ''),
                $isActive
            );
            $this->messageManager->addSuccessMessage(__('You saved the service provider key.'));
            $this->warnIfNoKeyIsActive();
            $this->dataPersistor->clear(self::DATA_PERSISTOR_KEY);

            if ($this->getRequest()->getParam('back')) {
                return $resultRedirect->setPath('*/*/edit', ['key_id' => $key->getKeyId()]);
            }

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        // The form must not show the private key again, so the kept form data does not contain the key.
        unset($data[ServiceProviderKeyInterface::PRIVATE_KEY]);
        $this->dataPersistor->set(self::DATA_PERSISTOR_KEY, $data);

        return $keyId
            ? $resultRedirect->setPath('*/*/edit', ['key_id' => $keyId])
            : $resultRedirect->setPath('*/*/new');
    }

    /**
     * Turn an existing key on or off.
     *
     * @param int $keyId
     * @param bool $isActive
     * @throws LocalizedException
     */
    private function setActive(int $keyId, bool $isActive): ServiceProviderKeyInterface
    {
        $key = $this->keyRepository->getById($keyId);
        $failures = $this->keyManager->setActive([$key], $isActive);
        if ($failures) {
            throw reset($failures);
        }

        return $key;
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

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterfaceFactory;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Save an SSO identity provider from the form.
 *
 * The admin verifies their identity first: a provider and its domains decide who can log in as which admin user. The
 * admin may not change the provider that controls their own SSO login.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_save';

    public const string DATA_PERSISTOR_KEY = 'visus_admin_sso_provider';

    /**
     * @param Context $context
     * @param ProviderRepositoryInterface $providerRepository
     * @param ProviderInterfaceFactory $providerFactory
     * @param DataPersistorInterface $dataPersistor
     * @param IdentityVerification $identityVerification
     * @param OwnSsoRecords $ownSsoRecords
     */
    public function __construct(
        Context $context,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly ProviderInterfaceFactory $providerFactory,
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
        $providerId = (int)($data[ProviderInterface::PROVIDER_ID] ?? 0);

        try {
            $this->identityVerification->verify($this->getRequest());
            if ($providerId) {
                $provider = $this->providerRepository->getById($providerId);
                $this->ownSsoRecords->assertUnlocked(
                    OwnSsoRecords::PROVIDER,
                    $providerId,
                    (string)$provider->getName()
                );
            } else {
                $provider = $this->providerFactory->create();

                // The code is in the URLs that the IdP knows, so it does not change after the creation.
                $provider->setCode(trim((string)($data[ProviderInterface::CODE] ?? '')));
            }

            $this->populate($provider, $data);
            $this->providerRepository->save($provider);

            $this->messageManager->addSuccessMessage(__('You saved the identity provider.'));
            $this->dataPersistor->clear(self::DATA_PERSISTOR_KEY);

            if ($this->getRequest()->getParam('back')) {
                return $resultRedirect->setPath('*/*/edit', ['provider_id' => $provider->getProviderId()]);
            }

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        $this->dataPersistor->set(self::DATA_PERSISTOR_KEY, $data);

        return $providerId
            ? $resultRedirect->setPath('*/*/edit', ['provider_id' => $providerId])
            : $resultRedirect->setPath('*/*/new');
    }

    /**
     * Copy the form values to the provider.
     *
     * @param ProviderInterface $provider
     * @param array<string,mixed> $data
     */
    private function populate(ProviderInterface $provider, array $data): void
    {
        $roleId = (int)($data[ProviderInterface::DEFAULT_ROLE_ID] ?? 0);
        $settings = $data[ProviderInterface::SETTINGS] ?? null;
        $settings = is_array($settings) ? $settings : [];

        // The form does not post dynamic rows when the admin removes the last one.
        $settings += [Settings::ADDITIONAL_USER_FIELDS => []];

        $provider->setName(trim((string)($data[ProviderInterface::NAME] ?? '')))
            ->setIsActive((bool)($data[ProviderInterface::IS_ACTIVE] ?? false))
            ->setIdpEntityId($this->toNullableString($data[ProviderInterface::IDP_ENTITY_ID] ?? null))
            ->setIdpSsoUrl($this->toNullableString($data[ProviderInterface::IDP_SSO_URL] ?? null))
            ->setIdpX509Cert($this->toNullableString($data[ProviderInterface::IDP_X509_CERT] ?? null))
            ->setNameIdFormat($this->toNullableString($data[ProviderInterface::NAME_ID_FORMAT] ?? null))
            ->setAutoProvision((bool)($data[ProviderInterface::AUTO_PROVISION] ?? false))
            ->setDefaultRoleId($roleId > 0 ? $roleId : null)
            ->setSettings($settings);
    }

    /**
     * Turn an empty form value into null.
     *
     * @param mixed $value
     */
    private function toNullableString(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string)$value) : '';

        return $value === '' ? null : $value;
    }
}

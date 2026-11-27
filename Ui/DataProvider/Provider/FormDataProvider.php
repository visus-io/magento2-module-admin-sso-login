<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\DataProvider\Provider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\Save;
use Visus\AdminSsoLogin\Model\Provider;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;
use Visus\AdminSsoLogin\Ui\DataProvider\LockedFormMeta;

/**
 * Data of the SSO identity provider form.
 *
 * The form is read-only for the provider that controls the SSO login of the admin.
 */
class FormDataProvider extends AbstractDataProvider
{
    public const string CERTIFICATE_SUMMARY = 'idp_x509_cert_summary';
    public const string SP_ENTITY_ID = 'sp_entity_id';
    public const string SP_ACS_URL = 'sp_acs_url';

    /**
     * The fieldsets that hold the values of a provider. The service provider values are read-only already.
     */
    private const array FIELDSETS = [
        'general',
        'identity_provider',
        'provisioning',
        'attribute_mapping',
        'role_mapping',
        'security',
    ];

    /**
     * @var array<int|string,array<string,mixed>>|null
     */
    private ?array $loadedData = null;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param DataPersistorInterface $dataPersistor
     * @param RequestInterface $request
     * @param Settings $settings
     * @param CertificateFormatter $certificateFormatter
     * @param Endpoints $endpoints
     * @param IdentityVerificationMeta $identityVerificationMeta
     * @param OwnSsoRecords $ownSsoRecords
     * @param LockedFormMeta $lockedFormMeta
     * @param array<string,mixed> $meta
     * @param array<string,mixed> $data
     */
    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly RequestInterface $request,
        private readonly Settings $settings,
        private readonly CertificateFormatter $certificateFormatter,
        private readonly Endpoints $endpoints,
        private readonly IdentityVerificationMeta $identityVerificationMeta,
        private readonly OwnSsoRecords $ownSsoRecords,
        private readonly LockedFormMeta $lockedFormMeta,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * @inheritDoc
     *
     * @return array<int|string,array<string,mixed>>
     */
    #[\Override]
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $this->loadedData = [];
        /** @var Provider $provider */
        foreach ($this->collection->getItems() as $provider) {
            $this->loadedData[$provider->getProviderId()] = $this->toFormData($provider);
        }

        // After a failed save, the form shows what the admin entered.
        $persisted = $this->dataPersistor->get(Save::DATA_PERSISTOR_KEY);
        if (is_array($persisted)) {
            $id = ($persisted[ProviderInterface::PROVIDER_ID] ?? null) ?: '';
            $settings = is_array($persisted[ProviderInterface::SETTINGS] ?? null)
                ? $persisted[ProviderInterface::SETTINGS]
                : [];
            $persisted[ProviderInterface::SETTINGS] = $this->keepPostedRows(
                $this->toFormSettings($settings),
                $settings
            );
            $this->loadedData[$id] = array_replace($this->loadedData[$id] ?? [], $persisted);
            $this->dataPersistor->clear(Save::DATA_PERSISTOR_KEY);
        }

        if (!$this->loadedData) {
            // A new provider starts with the default settings.
            $this->loadedData[''] = [
                ProviderInterface::IS_ACTIVE => '0',
                ProviderInterface::SETTINGS => $this->toFormSettings([]),
            ];
        }

        return $this->loadedData;
    }

    /**
     * @inheritDoc
     *
     * @return array<string,mixed>
     */
    #[\Override]
    public function getMeta(): array
    {
        $meta = parent::getMeta();
        $providerId = (int)$this->request->getParam($this->getRequestFieldName());
        if ($providerId) {
            // The code is in the URLs that the IdP knows, so it does not change after the creation.
            $meta['general']['children'][ProviderInterface::CODE]['arguments']['data']['config']['disabled'] = true;
        } else {
            // The URLs of the service provider contain the code, which a new provider does not have yet.
            $meta['service_provider']['arguments']['data']['config']['visible'] = false;
        }

        if ($this->ownSsoRecords->isLocked(OwnSsoRecords::PROVIDER, $providerId)) {
            return $this->lockedFormMeta->apply($meta, self::FIELDSETS);
        }

        return $this->identityVerificationMeta->apply($meta);
    }

    /**
     * Get the form values of a provider.
     *
     * @param Provider $provider
     * @return array<string,mixed>
     */
    private function toFormData(Provider $provider): array
    {
        $data = $provider->getData();
        $data[ProviderInterface::SETTINGS] = $this->toFormSettings($provider->getSettings());
        $certificates = (string)$provider->getIdpX509Cert();

        // A draft has no certificate yet.
        $data[self::CERTIFICATE_SUMMARY] = $certificates === ''
            ? ''
            : $this->certificateFormatter->format($certificates);
        $data[self::SP_ENTITY_ID] = $this->endpoints->getEntityId($provider);
        $data[self::SP_ACS_URL] = $this->endpoints->getAcsUrl($provider);

        return $data;
    }

    /**
     * Get the form values of the settings.
     *
     * The toggles compare their value with "1" and "0", as for a database flag. The role select compares its value with
     * a string. The additional user fields are only rows of the form, so the form posts them one time.
     *
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    private function toFormSettings(array $settings): array
    {
        $settings = $this->settings->normalize($settings);
        $settings[Settings::ADDITIONAL_USER_FIELDS] = $this->settings->toFormRows($settings);
        $settings[Settings::ATTRIBUTE_MAPPING] = array_intersect_key(
            $settings[Settings::ATTRIBUTE_MAPPING],
            array_flip(Settings::MAPPED_FIELDS)
        );

        foreach ($settings[Settings::ROLE_MAPPING][Settings::RULES] as &$rule) {
            $rule[Settings::ROLE_ID] = (string)$rule[Settings::ROLE_ID];
        }
        unset($rule);

        $toFlag = static fn (mixed $value): mixed => is_bool($value) ? ($value ? '1' : '0') : $value;
        $settings[Settings::ROLE_MAPPING] = array_map($toFlag, $settings[Settings::ROLE_MAPPING]);

        return array_map($toFlag, $settings);
    }

    /**
     * Keep the rows that the admin entered, after a failed save.
     *
     * The settings remove an invalid row. Without this step, the admin loses the data of that row.
     *
     * @param array<string,mixed> $formSettings
     * @param array<string,mixed> $posted The posted settings
     * @return array<string,mixed>
     */
    private function keepPostedRows(array $formSettings, array $posted): array
    {
        foreach ([Settings::CUSTOM_ATTRIBUTES, Settings::ADDITIONAL_USER_FIELDS] as $key) {
            if (is_array($posted[$key] ?? null)) {
                $formSettings[$key] = array_values($posted[$key]);
            }
        }

        $rules = $posted[Settings::ROLE_MAPPING][Settings::RULES] ?? null;
        if (is_array($rules)) {
            $formSettings[Settings::ROLE_MAPPING][Settings::RULES] = array_values($rules);
        }

        return $formSettings;
    }
}

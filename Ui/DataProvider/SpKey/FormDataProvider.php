<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\DataProvider\SpKey;

use IntlDateFormatter;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\SpKey\Save;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\CollectionFactory;
use Visus\AdminSsoLogin\Model\ServiceProviderKey;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;

/**
 * Data of the service provider key form.
 *
 * The form never receives the private key. A saved key shows only its certificate and its status. The admin verifies
 * their identity to save.
 */
class FormDataProvider extends AbstractDataProvider
{
    public const string CERTIFICATE_SUMMARY = 'certificate_summary';

    /**
     * The expiry time in the locale and the time zone of the admin. The form shows it as text and never posts it.
     */
    public const string EXPIRES_AT_LABEL = 'expires_at_label';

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
     * @param CertificateFormatter $certificateFormatter
     * @param TimezoneInterface $timezone
     * @param IdentityVerificationMeta $identityVerificationMeta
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
        private readonly CertificateFormatter $certificateFormatter,
        private readonly TimezoneInterface $timezone,
        private readonly IdentityVerificationMeta $identityVerificationMeta,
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
        /** @var ServiceProviderKey $key */
        foreach ($this->collection->getItems() as $key) {
            $this->loadedData[$key->getKeyId()] = [
                ServiceProviderKeyInterface::KEY_ID => $key->getKeyId(),
                ServiceProviderKeyInterface::X509_CERT => $key->getX509Cert(),
                ServiceProviderKeyInterface::IS_ACTIVE => $key->isActive() ? '1' : '0',
                self::CERTIFICATE_SUMMARY => $this->certificateFormatter->formatFingerprint(
                    (string)$key->getX509Cert()
                ),
                self::EXPIRES_AT_LABEL => $this->formatExpiry($key->getExpiresAt()),
            ];
        }

        // After a failed save, the form shows what the admin entered, except the private key.
        $persisted = $this->dataPersistor->get(Save::DATA_PERSISTOR_KEY);
        if (is_array($persisted)) {
            unset($persisted[ServiceProviderKeyInterface::PRIVATE_KEY]);
            $id = $persisted[ServiceProviderKeyInterface::KEY_ID] ?? null;
            $this->loadedData[$id ?: ''] = array_replace($this->loadedData[$id] ?? [], $persisted);
            $this->dataPersistor->clear(Save::DATA_PERSISTOR_KEY);
        }

        if (!$this->loadedData) {
            $this->loadedData[''] = [ServiceProviderKeyInterface::IS_ACTIVE => '1'];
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
        $fields = &$meta['general']['children'];
        if ((int)$this->request->getParam($this->getRequestFieldName())) {
            // The key pair of a saved key does not change. Generate or add a new key instead.
            $fields[ServiceProviderKeyInterface::X509_CERT]['arguments']['data']['config']['disabled'] = true;
            $fields[ServiceProviderKeyInterface::PRIVATE_KEY]['arguments']['data']['config']['visible'] = false;
            $fields[ServiceProviderKeyInterface::PRIVATE_KEY]['arguments']['data']['config']['validation'] = [];
        } else {
            $fields[self::CERTIFICATE_SUMMARY]['arguments']['data']['config']['visible'] = false;
            $fields[ServiceProviderKeyInterface::EXPIRES_AT]['arguments']['data']['config']['visible'] = false;
        }

        return $this->identityVerificationMeta->apply($meta);
    }

    /**
     * Describe the expiry time in the locale and the time zone of the admin, and mark a certificate that has expired.
     *
     * @param string|null $expiresAt The UTC time in Y-m-d H:i:s format
     */
    private function formatExpiry(?string $expiresAt): string
    {
        if ($expiresAt === null) {
            return '';
        }

        $label = $this->timezone->formatDateTime($expiresAt, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT);
        if (strtotime($expiresAt . ' UTC') <= time()) {
            return (string)__('%1 (expired)', $label);
        }

        return $label;
    }
}

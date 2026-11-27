<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\DataProvider\Domain;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Domain\Save;
use Visus\AdminSsoLogin\Model\Domain;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;
use Visus\AdminSsoLogin\Ui\DataProvider\LockedFormMeta;

/**
 * Data of the SSO domain form.
 *
 * The form is read-only for the domain that controls the SSO login of the admin. A saved domain shows the TXT record
 * that proves its ownership. The form data never contains the encrypted verification key.
 */
class FormDataProvider extends AbstractDataProvider
{
    public const string VERIFICATION_FIELDSET = 'ownership_verification';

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
     * @param IdentityVerificationMeta $identityVerificationMeta
     * @param RequestInterface $request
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
        private readonly IdentityVerificationMeta $identityVerificationMeta,
        private readonly RequestInterface $request,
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
        /** @var Domain $domain */
        foreach ($this->collection->getItems() as $domain) {
            $data = $domain->getData();
            unset($data[DomainInterface::VERIFICATION_KEY]);
            $this->loadedData[$domain->getDomainId()] = $data + $this->getVerificationData($domain);
        }

        // After a failed save, the form shows what the admin entered.
        $persisted = $this->dataPersistor->get(Save::DATA_PERSISTOR_KEY);
        if (is_array($persisted)) {
            $id = $persisted[DomainInterface::DOMAIN_ID] ?? null;
            $this->loadedData[$id ?: ''] = array_replace($this->loadedData[$id] ?? [], $persisted);
            $this->dataPersistor->clear(Save::DATA_PERSISTOR_KEY);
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
        $domainId = (int)$this->request->getParam($this->getRequestFieldName());
        if ($domainId <= 0) {
            // The first save of a new domain creates its verification record.
            $meta[self::VERIFICATION_FIELDSET]['arguments']['data']['config']['visible'] = false;
        }

        if ($this->ownSsoRecords->isLocked(OwnSsoRecords::DOMAIN, $domainId)) {
            return $this->lockedFormMeta->apply($meta, ['general']);
        }

        return $this->identityVerificationMeta->apply($meta);
    }

    /**
     * Get the form values that show the TXT record of the domain and its status.
     *
     * @param Domain $domain
     * @return array<string,string>
     */
    private function getVerificationData(Domain $domain): array
    {
        $verifiedAt = $domain->getVerifiedAt();
        $status = match (true) {
            $domain->isVerified() && $verifiedAt !== null => __('Verified since %1 (UTC)', $verifiedAt),
            $domain->isVerified() => __('Verified'),
            default => __('Not verified. SSO does not use this domain.'),
        };
        $record = $domain->getVerificationRecord();

        return [
            'verification_status' => (string)$status,
            'verification_type' => 'TXT',
            'verification_host' => (string)$domain->getDomain(),
            'verification_record' => $record
                ?? (string)__('The domain has no usable verification key. Save the domain to create one.'),
        ];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\Grid;

use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Service\CertificateFormatter;

/**
 * The collection never reads the private key, so neither the grid nor the export can show it.
 */
class Collection extends SearchResult
{
    public const string CERTIFICATE_SUMMARY = 'certificate_summary';

    /**
     * The columns that the grid may read.
     */
    private const array COLUMNS = [
        ServiceProviderKeyInterface::KEY_ID,
        ServiceProviderKeyInterface::X509_CERT,
        ServiceProviderKeyInterface::IS_ACTIVE,
        ServiceProviderKeyInterface::EXPIRES_AT,
        ServiceProviderKeyInterface::CREATED_AT,
        ServiceProviderKeyInterface::UPDATED_AT,
    ];

    /**
     * @param EntityFactoryInterface $entityFactory
     * @param LoggerInterface $logger
     * @param FetchStrategyInterface $fetchStrategy
     * @param ManagerInterface $eventManager
     * @param CertificateFormatter $certificateFormatter
     * @param string $mainTable
     * @param string $resourceModel
     * @throws LocalizedException
     */
    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        private readonly CertificateFormatter $certificateFormatter,
        string $mainTable,
        string $resourceModel
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $mainTable, $resourceModel);
    }

    /**
     * Select only the public columns.
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()], self::COLUMNS);

        return $this;
    }

    /**
     * Replace the certificate with its fingerprint, and remove its text.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        foreach ($this->_items as $item) {
            $certificate = (string)$item->getData(ServiceProviderKeyInterface::X509_CERT);
            $item->setData(self::CERTIFICATE_SUMMARY, $this->certificateFormatter->formatFingerprint($certificate));
            $item->unsetData(ServiceProviderKeyInterface::X509_CERT);
        }

        return $this;
    }
}

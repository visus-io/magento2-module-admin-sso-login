<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ProviderLog\Grid;

use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderLogInterface;
use Visus\AdminSsoLogin\Service\ProviderLog\ValueFormatter;

class Collection extends SearchResult
{
    /**
     * @param EntityFactoryInterface $entityFactory
     * @param LoggerInterface $logger
     * @param FetchStrategyInterface $fetchStrategy
     * @param ManagerInterface $eventManager
     * @param ValueFormatter $valueFormatter
     * @param string $mainTable
     * @param string $resourceModel
     * @throws LocalizedException
     */
    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        private readonly ValueFormatter $valueFormatter,
        string $mainTable,
        string $resourceModel
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $mainTable, $resourceModel);
    }

    /**
     * Make the old and new values readable.
     *
     * The grid and the export both read the items, so neither shows the text of a certificate.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        foreach ($this->_items as $item) {
            $field = (string)$item->getData(ProviderLogInterface::FIELD);
            foreach ([ProviderLogInterface::OLD_VALUE, ProviderLogInterface::NEW_VALUE] as $key) {
                $item->setData($key, $this->valueFormatter->format($field, $item->getData($key)));
            }
        }

        return $this;
    }
}

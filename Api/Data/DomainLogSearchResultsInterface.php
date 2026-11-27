<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface DomainLogSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return DomainLogInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param DomainLogInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface DomainSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return DomainInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param DomainInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

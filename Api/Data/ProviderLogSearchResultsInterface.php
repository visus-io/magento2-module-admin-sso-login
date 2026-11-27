<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface ProviderLogSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return ProviderLogInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param ProviderLogInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

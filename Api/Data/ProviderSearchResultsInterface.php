<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface ProviderSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return ProviderInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param ProviderInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface ServiceProviderKeyLogSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return ServiceProviderKeyLogInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param ServiceProviderKeyLogInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface IdentitySearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return IdentityInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param IdentityInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

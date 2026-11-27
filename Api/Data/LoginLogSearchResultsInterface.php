<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * @api
 */
interface LoginLogSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get the items.
     *
     * @return LoginLogInterface[]
     */
    #[\Override]
    public function getItems();

    /**
     * Set the items.
     *
     * @param LoginLogInterface[] $items
     * @return $this
     */
    #[\Override]
    public function setItems(array $items);
}

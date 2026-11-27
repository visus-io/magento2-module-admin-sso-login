<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Api\SearchResults;
use Visus\AdminSsoLogin\Api\Data\DomainLogSearchResultsInterface;

class DomainLogSearchResults extends SearchResults implements DomainLogSearchResultsInterface
{
}

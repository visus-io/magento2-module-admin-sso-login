<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model;

use Magento\Framework\Api\SearchResults;
use Visus\AdminSsoLogin\Api\Data\LoginLogSearchResultsInterface;

class LoginLogSearchResults extends SearchResults implements LoginLogSearchResultsInterface
{
}

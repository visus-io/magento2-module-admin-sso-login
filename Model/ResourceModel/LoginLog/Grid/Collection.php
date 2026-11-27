<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\LoginLog\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;

/**
 * Login log entries for the admin grid, with the email address of the admin user.
 */
class Collection extends SearchResult
{
    public const string ADMIN_EMAIL = 'admin_email';

    /**
     * Join the admin user.
     *
     * The join is a left join, because the log keeps the entries of a deleted admin user.
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();

        $this->getSelect()->joinLeft(
            ['admin_user' => $this->getTable('admin_user')],
            'admin_user.user_id = main_table.' . LoginLogInterface::ADMIN_USER_ID,
            [self::ADMIN_EMAIL => 'admin_user.email']
        );

        // Map the filters to the columns of their table, because the two tables have an email column.
        $this->addFilterToMap(LoginLogInterface::EMAIL, 'main_table.' . LoginLogInterface::EMAIL);
        $this->addFilterToMap(self::ADMIN_EMAIL, 'admin_user.email');

        return $this;
    }
}

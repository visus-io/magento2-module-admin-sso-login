<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\ApiToken\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * Unexpired API tokens of single sign-on accounts for the admin grid, with the email address of their user.
 */
class Collection extends SearchResult
{
    public const string ADMIN_EMAIL = 'admin_email';

    /**
     * Join the admin user, and leave out the expired tokens.
     *
     * The join is an inner join. When Magento deletes an admin user, the database also deletes the tokens of that user.
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();

        $this->getSelect()
            ->join(
                ['admin_user' => $this->getTable('admin_user')],
                'admin_user.user_id = main_table.admin_user_id',
                [self::ADMIN_EMAIL => 'admin_user.email']
            )
            ->where('main_table.expires_at > UTC_TIMESTAMP()');

        // Map the filters to the columns of their table, because both tables have some of these columns.
        foreach (['token_id', 'admin_user_id', 'created_at'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        $this->addFilterToMap(self::ADMIN_EMAIL, 'admin_user.email');

        return $this;
    }
}

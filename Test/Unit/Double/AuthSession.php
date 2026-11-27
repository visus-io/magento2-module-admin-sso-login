<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Double;

use Magento\Backend\Model\Auth\Session;
use Magento\User\Model\User;

/**
 * Declares the admin session's magic methods so that tests can mock them.
 *
 * The real session answers getUser(), setData() and unsetData() through __call().
 * PHPUnit 12 removed MockBuilder::addMethods(), so a mock can only configure
 * methods that a class declares. Mock this class with onlyMethods() instead.
 */
class AuthSession extends Session
{
    /**
     * @return User|null
     */
    public function getUser()
    {
        return parent::__call('getUser', []);
    }

    /**
     * @param string|array $key
     * @param mixed $value
     * @return $this
     */
    public function setData($key, $value = null)
    {
        return parent::__call('setData', [$key, $value]);
    }

    /**
     * @param string|array|null $key
     * @return $this
     */
    public function unsetData($key = null)
    {
        return parent::__call('unsetData', [$key]);
    }
}

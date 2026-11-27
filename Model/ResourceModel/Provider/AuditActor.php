<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel\Provider;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\User\Model\User;

/**
 * Tells the change log triggers who makes a change through Magento.
 *
 * The triggers cannot read the admin session. Thus this class puts the admin user and the IP address in
 * database session variables. A change from outside Magento does not set the variables, and the log then
 * shows only the database account.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class AuditActor
{
    public const string VARIABLE_USER_ID = '@visus_admin_sso_user_id';
    public const string VARIABLE_EMAIL = '@visus_admin_sso_email';
    public const string VARIABLE_IP_ADDRESS = '@visus_admin_sso_ip_address';

    private const string SET_VARIABLES = 'SET ' . self::VARIABLE_USER_ID . ' = ?, ' . self::VARIABLE_EMAIL . ' = ?, '
        . self::VARIABLE_IP_ADDRESS . ' = ?';

    /**
     * @param State $appState
     * @param AuthSession $authSession
     * @param RemoteAddress $remoteAddress
     */
    public function __construct(
        private readonly State $appState,
        private readonly AuthSession $authSession,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    /**
     * Give the logged in admin user and the remote IP address to the triggers.
     *
     * @param AdapterInterface $connection
     */
    public function apply(AdapterInterface $connection): void
    {
        $user = $this->getAdminUser();

        $connection->query(self::SET_VARIABLES, [
            $user === null ? null : (int)$user->getId(),
            $user?->getEmail(),
            $this->remoteAddress->getRemoteAddress() ?: null,
        ]);
    }

    /**
     * Clear the variables.
     *
     * Thus the log does not record a later change on the same connection as a change of this admin.
     *
     * @param AdapterInterface $connection
     */
    public function clear(AdapterInterface $connection): void
    {
        $connection->query(self::SET_VARIABLES, [null, null, null]);
    }

    /**
     * Get the logged in admin user.
     *
     * Outside the admin area (CLI, cron, API), there is no admin user. In that case, the method does not read the
     * session.
     */
    private function getAdminUser(): ?User
    {
        try {
            if ($this->appState->getAreaCode() !== Area::AREA_ADMINHTML) {
                return null;
            }
        } catch (LocalizedException) {
            return null;
        }

        return $this->authSession->getUser();
    }
}

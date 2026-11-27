<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The API tokens that admin users that single sign-on manages received after a re-authentication.
 *
 * The table keeps no token. A row names the admin user and the second of the iat claim of the token. The token
 * validator of Magento can read these two values.
 */
class ApiToken extends AbstractDb
{
    public const string DATE_FORMAT = 'Y-m-d H:i:s';

    private const string TOKEN_ID = 'token_id';
    private const string ADMIN_USER_ID = 'admin_user_id';
    private const string PROVIDER_ID = 'provider_id';
    private const string ISSUED_AT = 'issued_at';
    private const string EXPIRES_AT = 'expires_at';
    private const string IP_ADDRESS = 'ip_address';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_api_token', self::TOKEN_ID);
    }

    /**
     * Record an issued token.
     *
     * @param int $adminUserId
     * @param int|null $providerId The provider of the re-authentication
     * @param string $issuedAt The iat claim of the token in UTC, in the format Y-m-d H:i:s
     * @param string $expiresAt The expiry in UTC, in the format Y-m-d H:i:s
     * @param string|null $ipAddress
     * @throws LocalizedException
     */
    public function record(
        int $adminUserId,
        ?int $providerId,
        string $issuedAt,
        string $expiresAt,
        ?string $ipAddress
    ): void {
        $this->getConnection()->insert($this->getMainTable(), [
            self::ADMIN_USER_ID => $adminUserId,
            self::PROVIDER_ID => $providerId,
            self::ISSUED_AT => $issuedAt,
            self::EXPIRES_AT => $expiresAt,
            self::IP_ADDRESS => $ipAddress,
        ]);
    }

    /**
     * Tell if the admin user has an unexpired token with an iat claim at that second.
     *
     * @param int $adminUserId
     * @param string $issuedAt In UTC, in the format Y-m-d H:i:s
     * @throws LocalizedException
     */
    public function isActive(int $adminUserId, string $issuedAt): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [self::TOKEN_ID])
            ->where(self::ADMIN_USER_ID . ' = ?', $adminUserId)
            ->where(self::ISSUED_AT . ' = ?', $issuedAt)
            ->where(self::EXPIRES_AT . ' > UTC_TIMESTAMP()')
            ->limit(1);

        return $connection->fetchOne($select) !== false;
    }

    /**
     * Get the unexpired tokens of an admin user, the newest first.
     *
     * @param int $adminUserId
     * @return array<int,array{issued_at:string,expires_at:string,ip_address:string|null}>
     * @throws LocalizedException
     */
    public function getActive(int $adminUserId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [self::ISSUED_AT, self::EXPIRES_AT, self::IP_ADDRESS])
            ->where(self::ADMIN_USER_ID . ' = ?', $adminUserId)
            ->where(self::EXPIRES_AT . ' > UTC_TIMESTAMP()')
            ->order(self::ISSUED_AT . ' DESC')
            ->order(self::TOKEN_ID . ' DESC');

        return $connection->fetchAll($select);
    }

    /**
     * Delete the tokens of an admin user.
     *
     * @param int $adminUserId
     * @return int The number of deleted rows
     * @throws LocalizedException
     */
    public function deleteForUser(int $adminUserId): int
    {
        return (int)$this->getConnection()->delete(
            $this->getMainTable(),
            [self::ADMIN_USER_ID . ' = ?' => $adminUserId]
        );
    }

    /**
     * Delete the expired tokens.
     *
     * @return int The number of deleted rows
     * @throws LocalizedException
     */
    public function deleteExpired(): int
    {
        return (int)$this->getConnection()->delete(
            $this->getMainTable(),
            [self::EXPIRES_AT . ' <= UTC_TIMESTAMP()']
        );
    }
}

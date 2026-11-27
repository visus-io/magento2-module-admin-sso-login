<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Assertion extends AbstractDb
{
    private const string PROVIDER_ID = 'provider_id';
    private const string ASSERTION_ID_HASH = 'assertion_id_hash';
    private const string EXPIRES_AT = 'expires_at';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_assertion', self::ASSERTION_ID_HASH);
    }

    /**
     * Record an accepted assertion.
     *
     * The insert accepts the assertion. If two responses use the same ID at the same time, the primary key
     * lets only one insert succeed.
     *
     * @param int $providerId
     * @param string $assertionId
     * @param string $expiresAt The expiry time in UTC, in the format Y-m-d H:i:s
     * @return bool True if the method recorded the assertion. False if this is a second use of the assertion.
     * @throws LocalizedException
     */
    public function register(int $providerId, string $assertionId, string $expiresAt): bool
    {
        try {
            $this->getConnection()->insert(
                $this->getMainTable(),
                [
                    self::PROVIDER_ID => $providerId,
                    self::ASSERTION_ID_HASH => hash('sha256', $assertionId),
                    self::EXPIRES_AT => $expiresAt,
                ]
            );
        } catch (DuplicateException) {
            return false;
        }

        return true;
    }

    /**
     * Delete the expired assertions.
     *
     * @return int The number of deleted assertions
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

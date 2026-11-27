<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;

class AuthnRequest extends AbstractDb
{
    /**
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_request', 'request_id');
    }

    /**
     * Load a request that is not expired, and delete it.
     *
     * The delete accepts the request. If two responses use the same ID at the same time, only one delete
     * removes a row.
     *
     * @param AbstractModel $request
     * @param string $requestId
     * @return bool True if the method found a request that was not expired and deleted it
     * @throws LocalizedException
     */
    public function consume(AbstractModel $request, string $requestId): bool
    {
        $this->load($request, $requestId);
        if ($request->getId() === null) {
            return false;
        }

        $deleted = $this->getConnection()->delete(
            $this->getMainTable(),
            [
                AuthnRequestInterface::REQUEST_ID . ' = ?' => $requestId,
                AuthnRequestInterface::EXPIRES_AT . ' > UTC_TIMESTAMP()',
            ]
        );

        return $deleted === 1;
    }

    /**
     * Delete the expired requests.
     *
     * @return int The number of deleted requests
     * @throws LocalizedException
     */
    public function deleteExpired(): int
    {
        return $this->getConnection()->delete(
            $this->getMainTable(),
            [AuthnRequestInterface::EXPIRES_AT . ' <= UTC_TIMESTAMP()']
        );
    }

    /**
     * Tell the resource model that each save is an insert.
     *
     * The module only inserts requests. The caller sets the ID before the save.
     *
     * @param AbstractModel $object
     */
    #[\Override]
    protected function isObjectNotNew(AbstractModel $object): bool
    {
        return false;
    }
}

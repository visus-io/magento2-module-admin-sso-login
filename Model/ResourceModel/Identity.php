<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Service\Identity\NameIdHasher;

class Identity extends AbstractDb
{
    /**
     * @var array<string,array<int,mixed>>
     */
    protected $_serializableFields = [IdentityInterface::ATTRIBUTES => [[], []]];

    /**
     * @var NameIdHasher
     */
    private readonly NameIdHasher $nameIdHasher;

    /**
     * @param Context $context
     * @param NameIdHasher $nameIdHasher
     * @param string|null $connectionName
     */
    public function __construct(
        Context $context,
        NameIdHasher $nameIdHasher,
        ?string $connectionName = null
    ) {
        $this->nameIdHasher = $nameIdHasher;
        parent::__construct($context, $connectionName);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_identity', 'identity_id');
    }

    /**
     * Get the identity ID by provider and NameID hash.
     *
     * @param int $providerId
     * @param string $nameIdHash
     * @throws LocalizedException
     */
    public function getIdByProviderAndNameIdHash(int $providerId, string $nameIdHash): ?int
    {
        return $this->fetchId(IdentityInterface::NAME_ID_HASH, $providerId, $nameIdHash);
    }

    /**
     * Get the identity ID by provider and admin user.
     *
     * @param int $providerId
     * @param int $adminUserId
     * @throws LocalizedException
     */
    public function getIdByProviderAndAdminUser(int $providerId, int $adminUserId): ?int
    {
        return $this->fetchId(IdentityInterface::ADMIN_USER_ID, $providerId, $adminUserId);
    }

    /**
     * Tell if a provider links an identity to the admin user.
     *
     * @param int $adminUserId
     * @throws LocalizedException
     */
    public function hasAdminUser(int $adminUserId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [$this->getIdFieldName()])
            ->where(IdentityInterface::ADMIN_USER_ID . ' = ?', $adminUserId)
            ->limit(1);

        return $connection->fetchOne($select) !== false;
    }

    /**
     * Get the IDs of the providers that link an identity to the admin user.
     *
     * @param int $adminUserId
     * @return int[]
     * @throws LocalizedException
     */
    public function getProviderIdsByAdminUser(int $adminUserId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [IdentityInterface::PROVIDER_ID])
            ->where(IdentityInterface::ADMIN_USER_ID . ' = ?', $adminUserId);

        return array_map(static fn ($providerId): int => (int)$providerId, $connection->fetchCol($select));
    }

    /**
     * Calculate the hash again from the NameID before each save.
     *
     * This keeps the hash correct when a caller sets the NameID through setData().
     *
     * @param AbstractModel $object
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(AbstractModel $object): static
    {
        $object->setData(
            IdentityInterface::NAME_ID_HASH,
            $this->nameIdHasher->hash((string)$object->getData(IdentityInterface::NAME_ID))
        );

        return parent::_beforeSave($object);
    }

    /**
     * Get the identity ID for a provider and one other unique column.
     *
     * @param string $field
     * @param int $providerId
     * @param int|string $value
     * @throws LocalizedException
     */
    private function fetchId(string $field, int $providerId, int|string $value): ?int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [$this->getIdFieldName()])
            ->where(IdentityInterface::PROVIDER_ID . ' = ?', $providerId)
            ->where($field . ' = ?', $value);

        /** @var string|false $id The adapter returns false when there is no row. */
        $id = $connection->fetchOne($select);

        return $id === false ? null : (int)$id;
    }
}

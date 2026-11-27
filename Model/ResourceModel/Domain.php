<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Exception;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditActor;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;
use Throwable;

class Domain extends AbstractDb
{
    /**
     * Columns that only the ownership check changes.
     */
    private const array VERIFICATION_COLUMNS = [
        DomainInterface::VERIFICATION_KEY,
        DomainInterface::IS_VERIFIED,
        DomainInterface::VERIFIED_AT,
    ];

    /**
     * Model data key that keeps the verification values across a save, which leaves them out of the UPDATE.
     */
    private const string RESTORE_KEY = '_visus_sso_verification';

    /**
     * @var AuditActor
     */
    private readonly AuditActor $auditActor;

    /**
     * @var DomainNormalizer
     */
    private readonly DomainNormalizer $domainNormalizer;

    /**
     * @var EncryptorInterface
     */
    private readonly EncryptorInterface $encryptor;

    /**
     * @param Context $context
     * @param AuditActor $auditActor
     * @param DomainNormalizer $domainNormalizer
     * @param EncryptorInterface $encryptor
     * @param string|null $connectionName
     */
    public function __construct(
        Context $context,
        AuditActor $auditActor,
        DomainNormalizer $domainNormalizer,
        EncryptorInterface $encryptor,
        ?string $connectionName = null
    ) {
        $this->auditActor = $auditActor;
        $this->domainNormalizer = $domainNormalizer;
        $this->encryptor = $encryptor;
        parent::__construct($context, $connectionName);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_domain', 'domain_id');
    }

    /**
     * Save the domain, and give the admin identity to the triggers that write the change log.
     *
     * @param AbstractModel $object
     * @return $this
     * @throws AlreadyExistsException
     * @throws Exception
     */
    #[\Override]
    public function save(AbstractModel $object): static
    {
        $connection = $this->getConnection();
        $this->auditActor->apply($connection);

        try {
            return parent::save($object);
        } finally {
            $this->auditActor->clear($connection);
        }
    }

    /**
     * Delete the domain, and give the admin identity to the triggers that write the change log.
     *
     * @param AbstractModel $object
     * @return $this
     * @throws Exception
     */
    #[\Override]
    public function delete(AbstractModel $object): static
    {
        $connection = $this->getConnection();
        $this->auditActor->apply($connection);

        try {
            return parent::delete($object);
        } finally {
            $this->auditActor->clear($connection);
        }
    }

    /**
     * Get the domain ID by name.
     *
     * @param string $domain
     * @throws LocalizedException
     */
    public function getIdByDomain(string $domain): ?int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [$this->getIdFieldName()])
            ->where(DomainInterface::DOMAIN . ' = ?', $this->domainNormalizer->normalize($domain));

        /** @var string|false $id The adapter returns false when there is no row. */
        $id = $connection->fetchOne($select);

        return $id === false ? null : (int)$id;
    }

    /**
     * Mark the domain verified, if it still has the name and the key that the check used.
     *
     * The check runs on a domain that the caller loaded before the DNS query. An admin can rename the domain, or a
     * save can replace its key, in the meantime. The method locks the row and compares the stored name and the
     * decrypted stored key with those of the check, so a check of an old name never verifies a new one.
     *
     * The method writes only a change of the status. The verification time is the time when the domain became
     * verified.
     *
     * @param int $domainId
     * @param string $domain The normalized domain name that the check used
     * @param string $key The decrypted verification key that the check used
     * @return bool True if the status changed
     * @throws LocalizedException
     */
    public function markVerified(int $domainId, string $domain, #[\SensitiveParameter] string $key): bool
    {
        $connection = $this->getConnection();
        $connection->beginTransaction();
        try {
            $select = $connection->select()
                ->forUpdate(true)
                ->from($this->getMainTable(), [DomainInterface::DOMAIN, ...self::VERIFICATION_COLUMNS])
                ->where($this->getIdFieldName() . ' = ?', $domainId);
            $row = $connection->fetchRow($select);
            $changed = is_array($row)
                && !$row[DomainInterface::IS_VERIFIED]
                && $row[DomainInterface::DOMAIN] === $domain
                && $key !== ''
                && hash_equals($key, $this->decryptKey((string)$row[DomainInterface::VERIFICATION_KEY]))
                && $this->writeVerification($domainId, true);
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return $changed;
    }

    /**
     * Mark the domain unverified.
     *
     * A stale check may unverify a domain that an admin renamed in the meantime. That is harmless: the rename made the
     * domain unverified already.
     *
     * @param int $domainId
     * @return bool True if the status changed
     * @throws LocalizedException
     */
    public function markUnverified(int $domainId): bool
    {
        return $this->writeVerification($domainId, false);
    }

    /**
     * Write a change of the verification status, and give the admin identity to the triggers.
     *
     * @param int $domainId
     * @param bool $verified
     * @return bool True if the status changed
     * @throws LocalizedException
     */
    private function writeVerification(int $domainId, bool $verified): bool
    {
        $connection = $this->getConnection();
        $this->auditActor->apply($connection);

        try {
            $affected = $connection->update(
                $this->getMainTable(),
                [
                    DomainInterface::IS_VERIFIED => (int)$verified,
                    DomainInterface::VERIFIED_AT => $verified ? gmdate('Y-m-d H:i:s') : null,
                ],
                [
                    $this->getIdFieldName() . ' = ?' => $domainId,
                    DomainInterface::IS_VERIFIED . ' = ?' => (int)!$verified,
                ]
            );
        } finally {
            $this->auditActor->clear($connection);
        }

        return $affected > 0;
    }

    /**
     * Normalize the domain again before each save, and keep the verification state consistent.
     *
     * Normalizing again keeps the value normalized when a caller sets the domain through setData(). The verification
     * columns are not editable. A new domain receives a new key and starts unverified. For a saved domain, the save
     * writes a verification column only to reset it: a new domain name makes the domain unverified, so a verification
     * never carries over to another domain, and the save replaces a key that cannot be decrypted. Otherwise the save
     * leaves the columns out, so it cannot overwrite the result of an ownership check that ran after the load.
     *
     * @param AbstractModel $object
     * @return $this
     * @throws LocalizedException
     */
    #[\Override]
    protected function _beforeSave(AbstractModel $object): static
    {
        $domain = $this->domainNormalizer->normalize((string)$object->getData(DomainInterface::DOMAIN));
        $object->setData(DomainInterface::DOMAIN, $domain);

        $stored = $this->getStoredVerification((int)$object->getId());
        $write = [];
        if ($stored === null || $domain !== $stored[DomainInterface::DOMAIN]) {
            $write[DomainInterface::IS_VERIFIED] = 0;
            $write[DomainInterface::VERIFIED_AT] = null;
        }

        if ($this->decryptKey((string)($stored[DomainInterface::VERIFICATION_KEY] ?? '')) === '') {
            $write[DomainInterface::VERIFICATION_KEY] = $this->encryptor->encrypt(bin2hex(random_bytes(32)));
        }

        // The model keeps the current values. The save writes only the reset ones.
        $current = array_replace(array_intersect_key((array)$stored, array_flip(self::VERIFICATION_COLUMNS)), $write);
        $object->setData(self::RESTORE_KEY, $current);
        foreach (self::VERIFICATION_COLUMNS as $column) {
            if (array_key_exists($column, $write)) {
                $object->setData($column, $write[$column]);
            } else {
                $object->unsetData($column);
            }
        }

        return parent::_beforeSave($object);
    }

    /**
     * Give the model the verification values of the saved row again.
     *
     * @param AbstractModel $object
     * @return $this
     */
    #[\Override]
    protected function _afterSave(AbstractModel $object): static
    {
        $current = $object->getData(self::RESTORE_KEY);
        $object->unsetData(self::RESTORE_KEY);
        if (is_array($current)) {
            $object->addData($current);
        }

        return parent::_afterSave($object);
    }

    /**
     * Get the stored domain name and verification columns of a domain.
     *
     * The values come from the database, and not from the original data of the model, which a save does not update.
     *
     * @param int $domainId
     * @return array<string,mixed>|null Null for a new domain
     * @throws LocalizedException
     */
    private function getStoredVerification(int $domainId): ?array
    {
        if ($domainId <= 0) {
            return null;
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [DomainInterface::DOMAIN, ...self::VERIFICATION_COLUMNS])
            ->where($this->getIdFieldName() . ' = ?', $domainId);
        $row = $connection->fetchRow($select);

        return is_array($row) ? $row : null;
    }

    /**
     * Decrypt a stored verification key.
     *
     * @param string $encrypted
     * @return string The key, or an empty string when there is no key or it cannot be decrypted
     */
    private function decryptKey(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }

        try {
            return $this->encryptor->decrypt($encrypted);
        } catch (Throwable) {
            return '';
        }
    }
}

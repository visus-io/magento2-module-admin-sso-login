<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use Exception;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditActor;

class Provider extends AbstractDb
{
    /**
     * @var array<string,array<int,mixed>>
     */
    protected $_serializableFields = ['settings' => [[], []]];

    /**
     * @var AuditActor
     */
    private readonly AuditActor $auditActor;

    /**
     * @param Context $context
     * @param AuditActor $auditActor
     * @param string|null $connectionName
     */
    public function __construct(
        Context $context,
        AuditActor $auditActor,
        ?string $connectionName = null
    ) {
        $this->auditActor = $auditActor;
        parent::__construct($context, $connectionName);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('visus_admin_sso_provider', 'provider_id');
    }

    /**
     * Save the provider, and give the admin identity to the triggers that write the change log.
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
     * Delete the provider, and give the admin identity to the triggers that write the change log.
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
}

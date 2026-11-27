<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\ResourceModel;

use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Ddl\TriggerFactory;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditActor;

/**
 * The database triggers that write a change log.
 *
 * The database writes the log, so the log also contains a change from outside Magento. Each log has the columns
 * of the provider change log, except for the two columns that identify the changed row.
 */
abstract class AbstractAuditTriggers
{
    private const array EVENTS = [Trigger::EVENT_INSERT, Trigger::EVENT_UPDATE, Trigger::EVENT_DELETE];

    /**
     * @param ResourceConnection $resource
     * @param TriggerFactory $triggerFactory
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly TriggerFactory $triggerFactory
    ) {
    }

    /**
     * Get the table whose changes the triggers log.
     */
    abstract protected function getSourceTable(): string;

    /**
     * Get the table that the triggers write.
     */
    abstract protected function getLogTable(): string;

    /**
     * Get the columns of the source table that the triggers log.
     *
     * @return string[]
     */
    abstract protected function getAuditedColumns(): array;

    /**
     * Get the log column and the source column of the row ID.
     *
     * The log leaves the ID empty after a delete, because the source row is gone.
     *
     * @return array{string, string}
     */
    abstract protected function getIdColumns(): array;

    /**
     * Get the log column and the source column of the value that names the row.
     *
     * The log keeps the name after a delete.
     *
     * @return array{string, string}
     */
    abstract protected function getLabelColumns(): array;

    /**
     * Get the SQL expression of the value that the log keeps for a column of the OLD or NEW row.
     *
     * The log keeps the value. A subclass can keep a digest instead, for a column whose value the log must not contain.
     *
     * @param string $column The quoted name of the audited column
     * @param string $field The name of the audited column
     * @param string $row OLD or NEW
     */
    protected function getLoggedValue(string $column, string $field, string $row): string
    {
        return "$row.$column";
    }

    /**
     * Create the triggers, and replace those that exist.
     */
    public function create(): void
    {
        $connection = $this->resource->getConnection();
        foreach ($this->buildTriggers() as $event => $trigger) {
            $connection->dropTrigger($this->getTriggerName($event));
            $connection->createTrigger($trigger);
        }
    }

    /**
     * Drop the triggers.
     */
    public function drop(): void
    {
        $connection = $this->resource->getConnection();
        foreach (self::EVENTS as $event) {
            $connection->dropTrigger($this->getTriggerName($event));
        }
    }

    /**
     * Create again the triggers that are missing or that do not match their definition.
     *
     * Triggers are missing when a restored dump does not contain them. A changed trigger possibly does not write the
     * log.
     *
     * @return string[] The names of the triggers that the method created again
     */
    public function repair(): array
    {
        $connection = $this->resource->getConnection();
        $triggers = $this->buildTriggers();
        $select = $connection->select()
            ->from(
                ['information_schema.TRIGGERS'],
                ['TRIGGER_NAME', 'EVENT_OBJECT_TABLE', 'EVENT_MANIPULATION', 'ACTION_TIMING', 'ACTION_STATEMENT']
            )
            ->where('TRIGGER_SCHEMA = ?', $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION))
            ->where('TRIGGER_NAME IN (?)', array_map($this->getTriggerName(...), self::EVENTS));
        $installed = array_change_key_case($connection->fetchAssoc($select));

        $repaired = [];
        foreach ($triggers as $event => $trigger) {
            $name = $this->getTriggerName($event);
            if ($this->isInstalled($trigger, $event, $installed[$name] ?? null)) {
                continue;
            }

            $connection->dropTrigger($name);
            $connection->createTrigger($trigger);
            $repaired[] = $name;
        }

        return $repaired;
    }

    /**
     * Get the name of the trigger for an event.
     *
     * The name is in lower case, because the trigger definition changes its name to lower case.
     *
     * @param string $event
     */
    private function getTriggerName(string $event): string
    {
        return strtolower($this->resource->getTableName($this->getSourceTable()) . '_audit_' . $event);
    }

    /**
     * Build the trigger for each event.
     *
     * @return array<string, Trigger> The triggers, with the event as the key
     */
    private function buildTriggers(): array
    {
        $connection = $this->resource->getConnection();
        $sourceTable = $this->resource->getTableName($this->getSourceTable());
        $logTable = $connection->quoteIdentifier($this->resource->getTableName($this->getLogTable()));

        $triggers = [];
        foreach (self::EVENTS as $event) {
            $trigger = $this->triggerFactory->create();
            $trigger->setName($this->getTriggerName($event))
                ->setTime(Trigger::TIME_AFTER)
                ->setEvent($event)
                ->setTable($sourceTable);
            foreach ($this->getAuditedColumns() as $column) {
                $trigger->addStatement($this->getStatement($event, $logTable, $column));
            }

            $triggers[$event] = $trigger;
        }

        return $triggers;
    }

    /**
     * Tell if the trigger in the database is the correct trigger.
     *
     * @param Trigger $trigger
     * @param string $event
     * @param array<string,string>|null $installed The row from information_schema.TRIGGERS, or null if there is no row
     */
    private function isInstalled(Trigger $trigger, string $event, ?array $installed): bool
    {
        if ($installed === null) {
            return false;
        }

        // The adapter sends this body when it creates the trigger.
        $body = "BEGIN\n" . implode("\n", $trigger->getStatements()) . "\nEND";

        return $installed['EVENT_OBJECT_TABLE'] === $this->resource->getTableName($this->getSourceTable())
            && $installed['EVENT_MANIPULATION'] === $event
            && $installed['ACTION_TIMING'] === Trigger::TIME_AFTER
            && $this->normalize($installed['ACTION_STATEMENT']) === $this->normalize($body);
    }

    /**
     * Collapse the whitespace.
     *
     * Then the comparison of a trigger body does not depend on the layout that the server uses.
     *
     * @param string $sql
     */
    private function normalize(string $sql): string
    {
        return trim((string)preg_replace('/\s+/', ' ', $sql));
    }

    /**
     * Build the statement that logs one column for one event.
     *
     * An insert or a delete logs each column that has a value. An update logs the columns that have a new value.
     *
     * @param string $event
     * @param string $logTable The quoted name of the log table
     * @param string $field The name of the audited column
     */
    private function getStatement(string $event, string $logTable, string $field): string
    {
        $connection = $this->resource->getConnection();
        $column = $connection->quoteIdentifier($field);
        [$logIdColumn, $sourceIdColumn] = array_map($connection->quoteIdentifier(...), $this->getIdColumns());
        [$logLabelColumn, $sourceLabelColumn] = array_map(
            $connection->quoteIdentifier(...),
            $this->getLabelColumns()
        );

        [$condition, $id, $label, $oldValue, $newValue] = match ($event) {
            Trigger::EVENT_INSERT => [
                "NEW.$column IS NOT NULL",
                "NEW.$sourceIdColumn",
                "NEW.$sourceLabelColumn",
                'NULL',
                $this->getLoggedValue($column, $field, 'NEW'),
            ],
            Trigger::EVENT_UPDATE => [
                "NOT (OLD.$column <=> NEW.$column)",
                "NEW.$sourceIdColumn",
                "NEW.$sourceLabelColumn",
                $this->getLoggedValue($column, $field, 'OLD'),
                $this->getLoggedValue($column, $field, 'NEW'),
            ],
            Trigger::EVENT_DELETE => [
                "OLD.$column IS NOT NULL",
                'NULL',
                "OLD.$sourceLabelColumn",
                $this->getLoggedValue($column, $field, 'OLD'),
                'NULL',
            ],
            default => throw new InvalidArgumentException(sprintf('Unsupported trigger event "%s".', $event)),
        };

        return sprintf(
            'IF %s THEN INSERT INTO %s (%s, %s, `action`, `field`, `old_value`, `new_value`,'
            . ' `admin_user_id`, `admin_email`, `ip_address`, `db_user`)'
            . ' VALUES (%s, %s, \'%s\', \'%s\', %s, %s, %s, %s, %s, USER()); END IF',
            $condition,
            $logTable,
            $logIdColumn,
            $logLabelColumn,
            $id,
            $label,
            strtolower($event),
            $field,
            $oldValue,
            $newValue,
            AuditActor::VARIABLE_USER_ID,
            AuditActor::VARIABLE_EMAIL,
            AuditActor::VARIABLE_IP_ADDRESS
        );
    }
}

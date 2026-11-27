<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api\Data;

/**
 * Change to a service provider key.
 *
 * Database triggers write the entries, so the entries are read-only here.
 *
 * @api
 */
interface ServiceProviderKeyLogInterface
{
    public const string LOG_ID = 'log_id';
    public const string KEY_ID = 'key_id';
    public const string KEY_NUMBER = 'key_number';
    public const string ACTION = 'action';
    public const string FIELD = 'field';
    public const string OLD_VALUE = 'old_value';
    public const string NEW_VALUE = 'new_value';
    public const string ADMIN_USER_ID = 'admin_user_id';
    public const string ADMIN_EMAIL = 'admin_email';
    public const string IP_ADDRESS = 'ip_address';
    public const string DB_USER = 'db_user';
    public const string CREATED_AT = 'created_at';

    public const string ACTION_INSERT = 'insert';
    public const string ACTION_UPDATE = 'update';
    public const string ACTION_DELETE = 'delete';

    /**
     * Get the log ID.
     */
    public function getLogId(): ?int;

    /**
     * Get the key ID.
     *
     * The value is null after the deletion of the key.
     */
    public function getKeyId(): ?int;

    /**
     * Get the ID of the key, which the log keeps after the deletion of the key.
     */
    public function getKeyNumber(): ?int;

    /**
     * Get the action: insert, update or delete.
     */
    public function getAction(): ?string;

    /**
     * Get the name of the key column that changed.
     */
    public function getField(): ?string;

    /**
     * Get the value before the change.
     *
     * The value is null for an insert.
     */
    public function getOldValue(): ?string;

    /**
     * Get the value after the change.
     *
     * The value is null for a delete.
     */
    public function getNewValue(): ?string;

    /**
     * Get the admin user ID.
     *
     * The value is null if the change did not come from the admin panel.
     */
    public function getAdminUserId(): ?int;

    /**
     * Get the email address of the admin user at the time of the change.
     */
    public function getAdminEmail(): ?string;

    /**
     * Get the remote IP address.
     */
    public function getIpAddress(): ?string;

    /**
     * Get the database account that made the change.
     */
    public function getDbUser(): ?string;

    /**
     * Get the creation time.
     */
    public function getCreatedAt(): ?string;
}

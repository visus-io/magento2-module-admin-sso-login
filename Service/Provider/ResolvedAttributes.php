<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

/**
 * What the attributes of an assertion give the admin user, through the mapping of the provider.
 */
readonly class ResolvedAttributes
{
    /**
     * @param array<string,string> $userFields The value of each mapped admin user field that the assertion has
     * @param array<string,string[]> $customAttributes The values of each custom attribute that the assertion has
     * @param int|null $roleId The role of the first rule that matches, else the default role of the provider
     * @param bool $isRoleMatched True if a role rule matched
     * @param bool $isDenied True if the provider denies a user that matches no role rule, and no rule matched
     * @param bool $isRoleSynced True if the role applies at each login, and not only to a created user
     */
    public function __construct(
        public array $userFields,
        public array $customAttributes,
        public ?int $roleId,
        public bool $isRoleMatched,
        public bool $isDenied,
        public bool $isRoleSynced
    ) {
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\User\Model\User;

/**
 * The admin user that an SSO login will find. A test of the provider finds this user, and changes nothing.
 */
readonly class UserMatch
{
    /**
     * @param UserMatchOutcome $outcome
     * @param User|null $user The admin user that exists already, if any
     * @param string|null $reason Why the module will refuse the login
     * @param int|null $roleId The role that the login will give the admin user, if the login changes or creates a user
     */
    public function __construct(
        public UserMatchOutcome $outcome,
        public ?User $user = null,
        public ?string $reason = null,
        public ?int $roleId = null
    ) {
    }

    /**
     * Get the same match, refused for a reason.
     *
     * @param string $reason
     * @return self
     */
    public function refuse(string $reason): self
    {
        return new self(UserMatchOutcome::Refused, $this->user, $reason, $this->roleId);
    }
}

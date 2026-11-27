<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * The outcome of a re-authentication of a logged in admin user at their identity provider.
 */
readonly class ReauthResult
{
    /**
     * @param int $adminUserId The admin user who verifies their identity again
     * @param int|null $providerId
     * @param bool $isVerified True if the identity provider authenticated that same user just now
     * @param bool $isPhishingResistant True if the IdP used a phishing-resistant method
     * @param string|null $failureReason Null when the user is verified
     */
    public function __construct(
        public int $adminUserId,
        public ?int $providerId,
        public bool $isVerified,
        public bool $isPhishingResistant = false,
        public ?string $failureReason = null
    ) {
    }
}

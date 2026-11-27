<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * Keeps the result of a re-authentication until the admin session of its user takes it, one time.
 *
 * The ACS receives the response without the admin session. Thus it gives the result to the admin completion page with a
 * random token.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ReauthResultStore
{
    private const string KEY_PREFIX = 'visus_sso_reauth_';

    /**
     * @param ResultTokenStore $resultTokenStore
     */
    public function __construct(
        private readonly ResultTokenStore $resultTokenStore
    ) {
    }

    /**
     * Keep a result.
     *
     * @param ReauthResult $result
     * @return string The token of the result
     */
    public function save(ReauthResult $result): string
    {
        return $this->resultTokenStore->save(self::KEY_PREFIX, $this->toData($result));
    }

    /**
     * Get the result of an admin user, and delete it.
     *
     * @param string $token
     * @param int $adminUserId
     * @return ReauthResult|null Null when the token is unknown, expired, taken or of another admin user
     */
    public function take(#[\SensitiveParameter] string $token, int $adminUserId): ?ReauthResult
    {
        $array = $this->resultTokenStore->take(self::KEY_PREFIX, $token, 'admin_user_id', $adminUserId);

        return $array === null ? null : $this->fromData($array);
    }

    /**
     * Get a result as data to keep.
     *
     * @param ReauthResult $result
     * @return array{admin_user_id:int,provider_id:int|null,verified:bool,phishing_resistant:bool,reason:string|null}
     */
    private function toData(ReauthResult $result): array
    {
        return [
            'admin_user_id' => $result->adminUserId,
            'provider_id' => $result->providerId,
            'verified' => $result->isVerified,
            'phishing_resistant' => $result->isPhishingResistant,
            'reason' => $result->failureReason,
        ];
    }

    /**
     * Create a result from kept data.
     *
     * @param array<string,mixed> $data
     * @return ReauthResult|null Null when the data is not a result
     */
    private function fromData(array $data): ?ReauthResult
    {
        if (!is_int($data['admin_user_id'] ?? null) || !is_bool($data['verified'] ?? null)) {
            return null;
        }

        $providerId = $data['provider_id'] ?? null;
        $reason = $data['reason'] ?? null;

        return new ReauthResult(
            $data['admin_user_id'],
            is_int($providerId) ? $providerId : null,
            $data['verified'],
            ($data['phishing_resistant'] ?? null) === true,
            is_string($reason) ? $reason : null
        );
    }
}

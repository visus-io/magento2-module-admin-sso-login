<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

/**
 * Keeps the result of a test of a provider until the result page of the tester shows it, one time.
 *
 * The ACS receives the response without the admin session. Thus it gives the result to the admin result page with a
 * random token.
 */
readonly class TestResultStore
{
    private const string KEY_PREFIX = 'visus_sso_test_';

    /**
     * @param ResultTokenStore $resultTokenStore
     */
    public function __construct(
        private ResultTokenStore $resultTokenStore
    ) {
    }

    /**
     * Keep a result.
     *
     * @param TestResult $result
     * @return string The token of the result
     */
    public function save(TestResult $result): string
    {
        return $this->resultTokenStore->save(self::KEY_PREFIX, $result->toArray());
    }

    /**
     * Get the result of a tester, and delete it.
     *
     * @param string $token
     * @param int $testerId The admin user who views the result: only the tester receives it
     * @return array<string,mixed>|null Null when the token is unknown, expired or of another tester
     */
    public function take(#[\SensitiveParameter] string $token, int $testerId): ?array
    {
        return $this->resultTokenStore->take(self::KEY_PREFIX, $token, 'tester_id', $testerId);
    }
}

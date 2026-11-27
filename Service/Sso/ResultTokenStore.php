<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Keeps a result with a random token until its owner takes it, one time.
 *
 * The ACS receives a response without the admin session. Thus it gives the data of an admin page with a token. Only the
 * admin user that the result names receives it, and a result stays for the same time as a request.
 */
readonly class ResultTokenStore
{
    private const string TOKEN_PATTERN = '/^[0-9a-f]{32}$/';

    /**
     * @param CacheInterface $cache
     * @param Json $json
     */
    public function __construct(
        private CacheInterface $cache,
        private Json $json
    ) {
    }

    /**
     * Keep a result.
     *
     * @param string $prefix The cache key prefix of the kind of result
     * @param array<string,mixed> $result
     * @return string The token of the result
     */
    public function save(string $prefix, array $result): string
    {
        $token = bin2hex(random_bytes(16));
        $this->cache->save(
            (string)$this->json->serialize($result),
            $prefix . $token,
            [],
            AuthnRequestBuilder::LIFETIME
        );

        return $token;
    }

    /**
     * Get the result of an admin user, and delete it.
     *
     * @param string $prefix The cache key prefix of the kind of result
     * @param string $token
     * @param string $ownerKey The key of the result that holds the ID of its admin user
     * @param int $ownerId The admin user who takes the result
     * @return array<string,mixed>|null Null when the token is unknown, expired or of another admin user
     */
    public function take(string $prefix, #[\SensitiveParameter] string $token, string $ownerKey, int $ownerId): ?array
    {
        if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return null;
        }

        $key = $prefix . $token;
        $data = $this->cache->load($key);
        $result = is_string($data) && $data !== '' ? $this->json->unserialize($data) : null;
        if (!is_array($result) || ($result[$ownerKey] ?? null) !== $ownerId) {
            return null;
        }

        $this->cache->remove($key);

        return $result;
    }
}

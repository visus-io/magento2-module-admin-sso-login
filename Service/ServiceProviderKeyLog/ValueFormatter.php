<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKeyLog;

use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Service\CertificateFormatter;

/**
 * Makes the old and new values of a service provider key change log entry readable.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ValueFormatter
{
    /**
     * The number of digest characters that identify an encrypted private key.
     */
    private const int DIGEST_PREFIX_LENGTH = 16;

    /**
     * @param CertificateFormatter $certificateFormatter
     */
    public function __construct(
        private readonly CertificateFormatter $certificateFormatter
    ) {
    }

    /**
     * Format the value of a key column.
     *
     * The log holds the SHA-256 digest of the encrypted private key. The start of the digest is enough to tell
     * two keys apart.
     *
     * @param string $field The name of the key column
     * @param string|null $value
     */
    public function format(string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            ServiceProviderKeyInterface::X509_CERT => $this->certificateFormatter->format($value),
            ServiceProviderKeyInterface::IS_ACTIVE => (string)($value === '1' ? __('Yes') : __('No')),
            ServiceProviderKeyInterface::EXPIRES_AT => (string)__('%1 UTC', $value),
            ServiceProviderKeyInterface::PRIVATE_KEY => (string)__(
                'Encrypted key, SHA-256 %1…',
                substr($value, 0, self::DIGEST_PREFIX_LENGTH)
            ),
            default => $value,
        };
    }
}

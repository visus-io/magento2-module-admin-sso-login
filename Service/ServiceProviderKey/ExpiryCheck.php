<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use IntlDateFormatter;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Model\Config;

/**
 * Tells when the service provider certificates expire soon.
 *
 * Only the active key whose certificate expires last counts. During a key rollover, a newer key that stays valid after
 * the warning period replaces the old key. Thus the module does not warn about the expiry of the old key.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ExpiryCheck
{
    private const int SECONDS_PER_DAY = 86400;

    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param Config $config
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        private readonly ServiceProviderKeyRepositoryInterface $keyRepository,
        private readonly Config $config,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * Get the status of the certificate that expires last, if it expires within the warning period.
     *
     * @return ExpiryStatus|null Null when no key is active, or when an active key stays valid past the period
     */
    public function get(): ?ExpiryStatus
    {
        $lastKey = null;
        $lastExpiry = 0;
        foreach ($this->keyRepository->getActiveList() as $key) {
            $expiresAt = $key->getExpiresAt();
            $expiry = $expiresAt === null ? 0 : (int)strtotime($expiresAt . ' UTC');
            if ($lastKey === null || $expiry > $lastExpiry) {
                $lastKey = $key;
                $lastExpiry = $expiry;
            }
        }

        if ($lastKey === null) {
            return null;
        }

        $secondsLeft = $lastExpiry - time();
        $daysLeft = (int)ceil($secondsLeft / self::SECONDS_PER_DAY);
        if ($daysLeft > $this->config->getSpKeyExpiryWarningDays()) {
            return null;
        }

        return new ExpiryStatus(
            $lastKey,
            $daysLeft,
            $this->timezone->formatDateTime(
                (string)$lastKey->getExpiresAt(),
                IntlDateFormatter::MEDIUM,
                IntlDateFormatter::SHORT
            )
        );
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Lifetime of a change log, in days.
 *
 * If the lifetime is short, the cleanup cron job can delete the record of a recent change. Thus the lifetime must be 0
 * or at least MIN_DAYS. The value 0 keeps the entries with no time limit.
 */
class ChangeLogLifetime extends Value
{
    public const int MIN_DAYS = 90;

    /**
     * Refuse a lifetime that is not 0 and shorter than the minimum.
     *
     * @return $this
     * @throws LocalizedException
     */
    #[\Override]
    public function beforeSave(): static
    {
        $value = trim((string)$this->getValue());
        if (!ctype_digit($value) || ((int)$value !== 0 && (int)$value < self::MIN_DAYS)) {
            throw new LocalizedException(__(
                'The change log lifetime must be 0 or at least %1 days. The value 0 keeps the entries with no time'
                . ' limit.',
                self::MIN_DAYS
            ));
        }

        $this->setValue((string)(int)$value);

        return parent::beforeSave();
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * List of email addresses, separated by commas.
 *
 * The model removes the spaces around each address, and saves the addresses separated by ", ". You can save an empty
 * value.
 */
class EmailList extends Value
{
    /**
     * Refuse a value that contains an invalid email address.
     *
     * @return $this
     * @throws LocalizedException
     */
    #[\Override]
    public function beforeSave(): static
    {
        $emails = array_values(array_filter(preg_split('/[,;\s]+/', (string)$this->getValue()) ?: []));
        foreach ($emails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new LocalizedException(__('"%1" is not a valid email address.', $email));
            }
        }

        $this->setValue(implode(', ', array_unique($emails)));

        return parent::beforeSave();
    }
}

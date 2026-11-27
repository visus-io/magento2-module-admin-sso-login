<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * The admin user fields that an IdP attribute can fill, besides the email and the names.
 */
readonly class UserField implements OptionSourceInterface
{
    /**
     * @param Settings $settings
     */
    public function __construct(
        private Settings $settings
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->settings->getAdditionalUserFields() as $field => $label) {
            $options[] = ['value' => $field, 'label' => $label];
        }

        return $options;
    }
}

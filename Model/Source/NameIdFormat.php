<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat as Format;

/**
 * The SAML NameID formats that a provider may use.
 */
readonly class NameIdFormat implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Format::cases() as $format) {
            if (!$format->isSupported()) {
                continue;
            }

            $label = match ($format) {
                Format::Unspecified => __('Unspecified'),
                Format::EmailAddress => __('Email Address'),
                Format::Persistent => __('Persistent Identifier'),
            };
            $options[] = ['value' => $format->value, 'label' => $label];
        }

        return $options;
    }
}

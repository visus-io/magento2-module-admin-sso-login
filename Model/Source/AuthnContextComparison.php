<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison as Comparison;

/**
 * The comparisons of a requested authentication context that a provider may use.
 */
readonly class AuthnContextComparison implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Comparison::cases() as $comparison) {
            if (!$comparison->isSupported()) {
                continue;
            }

            $label = match ($comparison) {
                Comparison::Exact => __('Exact'),
                Comparison::Minimum => __('Minimum'),
                Comparison::Better => __('Better'),
            };
            $options[] = ['value' => $comparison->value, 'label' => $label];
        }

        return $options;
    }
}

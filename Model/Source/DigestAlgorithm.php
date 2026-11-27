<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Saml\Signature\DigestAlgorithm as Algorithm;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * The XML signature digest algorithms that a provider may use.
 */
readonly class DigestAlgorithm implements OptionSourceInterface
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
        foreach ($this->settings->getDigestAlgorithms() as $algorithm) {
            $label = match ($algorithm) {
                Algorithm::Sha256 => __('SHA-256'),
                Algorithm::Sha384 => __('SHA-384'),
                Algorithm::Sha512 => __('SHA-512'),
            };
            $options[] = ['value' => $algorithm->value, 'label' => $label];
        }

        return $options;
    }
}

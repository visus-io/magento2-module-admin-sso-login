<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm as Algorithm;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * The XML signature algorithms that a provider may use.
 */
readonly class SignatureAlgorithm implements OptionSourceInterface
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
        foreach ($this->settings->getSignatureAlgorithms() as $algorithm) {
            $label = match ($algorithm) {
                Algorithm::RsaSha256 => __('RSA-SHA256'),
                Algorithm::RsaSha384 => __('RSA-SHA384'),
                Algorithm::RsaSha512 => __('RSA-SHA512'),
            };
            $options[] = ['value' => $algorithm->value, 'label' => $label];
        }

        return $options;
    }
}

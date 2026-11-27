<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Visus\AdminSsoLogin\Service\Provider\AttributePresets;

/**
 * The attribute presets of the provider form.
 *
 * Each option has the mapping and the group attribute of its preset, which the form fills in. The option also has
 * the note that tells the admin what to configure in the IdP.
 */
readonly class AttributePreset implements OptionSourceInterface
{
    /**
     * @param AttributePresets $attributePresets
     */
    public function __construct(
        private AttributePresets $attributePresets
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->attributePresets->getAll() as $code => $preset) {
            $note = $preset[AttributePresets::NOTE];
            $options[] = [
                'value' => $code,
                'label' => __($preset[AttributePresets::LABEL]),
                'mapping' => $preset[AttributePresets::MAPPING],
                'groups' => $preset[AttributePresets::GROUPS],
                'note' => $note === null ? null : (string)__($note),
            ];
        }

        return $options;
    }
}

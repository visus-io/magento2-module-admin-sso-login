<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\DataProvider;

/**
 * Makes a form read-only, for a record that controls the SSO login of the admin, who may only view it.
 *
 * A disabled fieldset disables its fields and dynamic rows. The admin saves nothing, so the identity verification
 * fieldset is not there.
 */
readonly class LockedFormMeta
{
    /**
     * Disable the fieldsets of the meta of a form, and remove the identity verification.
     *
     * @param array<string,mixed> $meta
     * @param string[] $fieldsets The names of the fieldsets that hold the values of the record
     * @return array<string,mixed>
     */
    public function apply(array $meta, array $fieldsets): array
    {
        foreach ($fieldsets as $fieldset) {
            $meta[$fieldset]['arguments']['data']['config']['disabled'] = true;
        }

        $meta[IdentityVerificationMeta::FIELDSET]['arguments']['data']['config']['visible'] = false;

        return $meta;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\DataProvider;

use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Fits the identity verification fieldset of a form to the logged in admin user.
 *
 * A user with a password enters it. For a user that single sign-on manages, a button replaces the password field. This
 * button verifies the identity of the user again at their identity provider.
 */
readonly class IdentityVerificationMeta
{
    public const string FIELDSET = 'identity_verification';
    public const string BUTTON = 'reauth_button';

    /**
     * @param IdentityVerification $identityVerification
     */
    public function __construct(
        private IdentityVerification $identityVerification
    ) {
    }

    /**
     * Add the identity verification of the logged in admin user to the meta of a form.
     *
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    public function apply(array $meta): array
    {
        if (!$this->identityVerification->isManaged()) {
            return $meta;
        }

        $children = &$meta[self::FIELDSET]['children'];
        $children[IdentityVerification::PASSWORD_PARAM]['arguments']['data']['config'] = [
            'visible' => false,
            'validation' => ['required-entry' => false],
        ];
        $children[self::BUTTON]['arguments']['data']['config'] = [
            'visible' => true,
            'url' => $this->identityVerification->getReauthUrl(),
        ];

        return $meta;
    }
}

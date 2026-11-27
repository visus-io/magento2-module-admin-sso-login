<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\Backend;

use Magento\Backend\Block\Widget\Form\Generic;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Escaper;
use Magento\Framework\Serialize\Serializer\Json;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * For an admin user that single sign-on manages, replaces the password of the identity check with a re-authentication.
 *
 * My Account, the user, role and integration forms ask the current admin user for their password before a save. A user
 * that SSO manages has no password of their own. Thus a button replaces the field, and this button verifies the
 * identity of the user again at the identity provider, in a popup. The field stays as a hidden placeholder, as Adobe
 * IMS does, because some saves refuse an empty password before the identity check.
 */
readonly class IdentityVerificationButton
{
    public const string BUTTON_FIELD = 'visus_sso_reauth';

    /**
     * The value of the hidden password field. The user and role saves refuse an empty password before the identity
     * check. For a user that SSO manages, the identity check then ignores this value.
     */
    public const string PASSWORD_PLACEHOLDER = 'sso-reauth';

    private const string VERIFICATION_FIELDSET = 'current_user_verification_fieldset';
    private const string PASSWORD_FIELD = 'current_password';

    /**
     * @param IdentityVerification $identityVerification
     * @param Escaper $escaper
     * @param Json $json
     */
    public function __construct(
        private IdentityVerification $identityVerification,
        private Escaper $escaper,
        private Json $json
    ) {
    }

    /**
     * Replace the password field before the form renders.
     *
     * @param Generic $subject
     * @return null
     */
    public function beforeGetFormHtml(Generic $subject)
    {
        $form = $subject->getForm();
        $fieldset = is_object($form) ? $form->getElement(self::VERIFICATION_FIELDSET) : null;
        if (!$fieldset instanceof Fieldset || !$this->identityVerification->isManaged()) {
            return null;
        }

        foreach ($fieldset->getElements() as $element) {
            if ($element->getId() === self::PASSWORD_FIELD) {
                $element->setType('hidden');
                $element->setData('class', '');
                $element->setData('required', false);
                $element->setData('value', self::PASSWORD_PLACEHOLDER);
            }
        }

        $fieldset->setLegend(__('Identity Verification'));
        $fieldset->addField(self::BUTTON_FIELD, 'note', [
            'label' => __('Identity Verification'),
            'text' => $this->getButtonHtml(),
            'note' => __('To save, sign in again at your identity provider.'),
        ]);

        return null;
    }

    /**
     * Get the HTML of the button that starts the re-authentication.
     */
    private function getButtonHtml(): string
    {
        $init = (string)$this->json->serialize([
            'Visus_AdminSsoLogin/js/reauth/verify-button' => ['url' => $this->identityVerification->getReauthUrl()],
        ]);

        return '<button type="button" id="' . self::BUTTON_FIELD . '" class="action-secondary"'
            . ' data-mage-init="' . $this->escaper->escapeHtmlAttr($init) . '">'
            . $this->escaper->escapeHtml(__('Verify with Your Identity Provider'))
            . '</button>';
    }
}

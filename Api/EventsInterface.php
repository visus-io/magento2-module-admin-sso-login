<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

/**
 * The events that the module dispatches for single sign-on actions.
 *
 * The events tell observers what happened. To change what the module does, such as the attributes or the role of a
 * login, use a plugin. The models of the module also dispatch the save and delete events of Magento, with the prefix
 * visus_admin_sso_, such as visus_admin_sso_provider_save_after. Database triggers write the change logs, and some
 * changes write the table directly, such as the verification of a domain and the password that a login replaces. These
 * writes dispatch no model event.
 *
 * Magento does not catch an exception of an observer. Thus an observer that throws stops the action, and the browser
 * receives a failed SSO login. What the module already did stays done:
 * - USER_RESOLVE_AFTER: the module already saved the admin user and its identity, and replaced the password of a linked
 *   user. A LocalizedException gives a failure entry in the login log and LOGIN_FAILURE. Any other exception goes only
 *   to the system log.
 * - LOGIN_SUCCESS: the login log already has a success entry.
 *
 * @api
 */
interface EventsInterface
{
    /**
     * An SSO login logged an admin user in.
     *
     * Data:
     * - user: Magento\User\Model\User
     * - provider: Visus\AdminSsoLogin\Api\Data\ProviderInterface
     * - name_id: string
     * - email: string|null
     * - attributes: Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes
     * - is_phishing_resistant: bool
     *
     * Magento's backend_auth_user_login_success also fires, before this event, with the user only.
     */
    public const string LOGIN_SUCCESS = 'visus_admin_sso_login_success';

    /**
     * The module refused an SSO login. Magento's backend_auth_user_login_failed does not fire for an SSO login.
     *
     * Data:
     * - provider: Visus\AdminSsoLogin\Api\Data\ProviderInterface|null, null when the ACS URL names no active provider
     * - name_id: string|null, unverified when the response failed its checks
     * - email: string|null
     * - admin_user_id: int|null, the admin user of the login when the module found one
     * - reason: string
     */
    public const string LOGIN_FAILURE = 'visus_admin_sso_login_failure';

    /**
     * An SSO login found, linked or created its admin user, and copied the fields of the identity provider to it.
     * The event fires before the module checks that the user may log in.
     *
     * Data:
     * - user: Magento\User\Model\User
     * - identity: Visus\AdminSsoLogin\Api\Data\IdentityInterface, with the custom attributes of the login
     * - provider: Visus\AdminSsoLogin\Api\Data\ProviderInterface
     * - attributes: Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes
     * - is_new: bool, true when the login created the admin user
     * - is_role_changed: bool, true when the login changed the role of the admin user
     * - is_linked: bool, true when the login linked an existing admin user to the provider for the first time, and
     *   replaced its password with a random one
     */
    public const string USER_RESOLVE_AFTER = 'visus_admin_sso_user_resolve_after';

    /**
     * A logged in admin user verified their identity again at their identity provider, or failed to.
     *
     * The event reports the checks of the response. The completion page can still refuse a verified result: a session
     * that logged in with a phishing-resistant method needs a phishing-resistant re-authentication too. The ACS has no
     * access to the admin session of the user, so it cannot make this check. For a refused result, the event and the
     * login log show a success, and the admin session receives no proof.
     *
     * Data:
     * - result: Visus\AdminSsoLogin\Service\Sso\ReauthResult
     * - admin_user_id: int
     * - provider_id: int|null
     */
    public const string REAUTH_AFTER = 'visus_admin_sso_reauth_after';

    /**
     * The module issued an admin API token to an admin user that single sign-on manages.
     *
     * Data:
     * - admin_user_id: int
     * - provider_id: int|null
     * - expires_at: DateTimeImmutable, in UTC
     */
    public const string API_TOKEN_ISSUED = 'visus_admin_sso_api_token_issued';

    /**
     * The module revoked all admin API tokens of an admin user.
     *
     * Data:
     * - admin_user_id: int
     */
    public const string API_TOKEN_REVOKED = 'visus_admin_sso_api_token_revoked';
}

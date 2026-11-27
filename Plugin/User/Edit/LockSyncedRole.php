<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User\Edit;

use Magento\Framework\Escaper;
use Magento\User\Block\User\Edit\Tab\Roles;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;

/**
 * Locks the role grid of the user edit form when a provider sets the role of the admin user at each login.
 *
 * The grid renderer of Magento cannot disable its radios, so the plugin adds the attribute to the rendered radios. The
 * browser does not post disabled radios, and KeepManagedFields always keeps the stored role. The full page also shows a
 * notice. The reload of the grid does not show the notice, because the grid renders in the same container.
 */
readonly class LockSyncedRole
{
    public const string CONTAINER_CLASS = 'visus-sso-locked-role';

    private const string GRID_ACTION = 'rolesgrid';
    private const string RADIO_PATTERN = '/<input(?=[^>]*\btype="radio")(?=[^>]*\bname="roles\[\]")/';

    /**
     * @param UserFactory $userFactory
     * @param ManagedFields $managedFields
     * @param Escaper $escaper
     */
    public function __construct(
        private UserFactory $userFactory,
        private ManagedFields $managedFields,
        private Escaper $escaper
    ) {
    }

    /**
     * Disable the role radios of an admin user whose role a provider sets.
     *
     * @param Roles $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(Roles $subject, $result)
    {
        $request = $subject->getRequest();
        $userId = (int)$request->getParam('user_id');
        if (!is_string($result) || $userId <= 0) {
            return $result;
        }

        $user = $this->userFactory->create()->load($userId);
        if (!$user->getId() || !$this->managedFields->isRoleManaged($user)) {
            return $result;
        }

        $html = (string)preg_replace(self::RADIO_PATTERN, '<input disabled="disabled"', $result);
        if (strtolower((string)$request->getActionName()) === self::GRID_ACTION) {
            return $html;
        }

        $notice = __('The identity provider sets the role of this user at each sign-in. Change it there.');

        return '<div class="' . self::CONTAINER_CLASS . '">'
            . '<div class="message message-notice">' . $this->escaper->escapeHtml($notice) . '</div>'
            . $html
            . '</div>';
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User;

use Exception;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Backend\App\ConfigInterface;
use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Email\Model\BackendTemplate;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\User\Api\Data\UserInterface;
use Magento\User\Model\NotificatorException;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\Spi\NotificatorInterface;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

/**
 * Answers a forgotten password of a user that single sign-on manages with a notice to sign in through SSO.
 *
 * The user receives no reset link, and the plugin clears the reset token that Magento issued. The forgot password page
 * shows the same message as for all other users, so it does not tell which accounts use SSO.
 */
readonly class SendSsoNotice
{
    public const string TEMPLATE_PATH = 'admin/visus_sso/forgot_email_template';
    private const string IDENTITY_PATH = 'admin/emails/forgot_email_identity';

    /**
     * @param ManagedUser $managedUser
     * @param TransportBuilder $transportBuilder
     * @param ConfigInterface $config
     * @param StoreManagerInterface $storeManager
     * @param BackendHelper $backendHelper
     * @param UserResource $userResource
     */
    public function __construct(
        private ManagedUser $managedUser,
        private TransportBuilder $transportBuilder,
        private ConfigInterface $config,
        private StoreManagerInterface $storeManager,
        private BackendHelper $backendHelper,
        private UserResource $userResource
    ) {
    }

    /**
     * Send the SSO notice instead of the reset link to a user that SSO manages.
     *
     * @param NotificatorInterface $subject
     * @param callable $proceed
     * @param UserInterface $user
     * @throws NotificatorException
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundSendForgotPassword(
        NotificatorInterface $subject,
        callable $proceed,
        UserInterface $user
    ): void {
        if (!$this->managedUser->isManaged($user)) {
            $proceed($user);

            return;
        }

        $this->clearResetToken($user);
        $name = $user->getFirstName() . ' ' . $user->getLastName();

        try {
            $this->transportBuilder
                ->setTemplateIdentifier($this->config->getValue(self::TEMPLATE_PATH))
                ->setTemplateModel(BackendTemplate::class)
                ->setTemplateOptions(['area' => FrontNameResolver::AREA_CODE, 'store' => Store::DEFAULT_STORE_ID])
                ->setTemplateVars([
                    'username' => $name,
                    'user' => $user,
                    'login_url' => $this->backendHelper->getHomePageUrl(),
                    'store' => $this->storeManager->getStore(Store::DEFAULT_STORE_ID),
                ])
                ->setFrom($this->config->getValue(self::IDENTITY_PATH))
                ->addTo((string)$user->getEmail(), $name)
                ->getTransport()
                ->sendMessage();
        } catch (Exception $exception) {
            throw new NotificatorException(__($exception->getMessage()), $exception);
        }
    }

    /**
     * Clear the reset token that the forgot password page issued, so no link can use it.
     *
     * @param UserInterface $user
     * @throws NotificatorException
     */
    private function clearResetToken(UserInterface $user): void
    {
        if (!$user instanceof User || !$user->getId()) {
            return;
        }

        $user->setRpToken(null)->setRpTokenCreatedAt(null);

        try {
            $this->userResource->save($user);
        } catch (Exception $exception) {
            throw new NotificatorException(__($exception->getMessage()), $exception);
        }
    }
}

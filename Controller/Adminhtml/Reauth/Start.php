<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Reauth;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\ReauthResult;
use Visus\AdminSsoLogin\Service\Sso\ReauthResultStore;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Service\Sso\RequestStarter;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;

/**
 * Starts a re-authentication of the logged in admin user, in the popup of the identity verification button.
 *
 * The user signs in again at the provider of their SSO login, or at a provider that links them. The ACS sends the
 * response to the completion page. A re-authentication that cannot start goes to the completion page immediately, with
 * the reason.
 */
class Start extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Magento_Backend::admin';
    public const string ROUTE = 'visus_sso/reauth/start';

    /**
     * @param Context $context
     * @param ManagedUser $managedUser
     * @param SsoSession $ssoSession
     * @param ProviderRepositoryInterface $providerRepository
     * @param RequestStarter $requestStarter
     * @param ReauthResultStore $reauthResultStore
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly ManagedUser $managedUser,
        private readonly SsoSession $ssoSession,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly RequestStarter $requestStarter,
        private readonly ReauthResultStore $reauthResultStore,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Redirect to the identity provider.
     */
    #[\Override]
    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $user = $this->_auth->getUser();
        $userId = (int)$user->getId();
        $providerId = null;

        try {
            if (!$this->managedUser->isManaged($user)) {
                throw new LoginException('Single sign-on does not manage this admin user.');
            }

            $providerId = $this->getProviderId($user);

            return $redirect->setUrl($this->requestStarter->start(
                $this->providerRepository->getById($providerId),
                RequestPurpose::Reauth,
                $userId
            ));
        } catch (LoginException | LocalizedException $exception) {
            $reason = 'The re-authentication cannot start: ' . $exception->getMessage();
        } catch (Throwable $exception) {
            $this->logger->error('The SSO re-authentication cannot start.', ['exception' => $exception]);
            $reason = 'The re-authentication cannot start. See the system log.';
        }

        $token = $this->reauthResultStore->save(new ReauthResult($userId, $providerId, false, failureReason: $reason));

        return $redirect->setPath(Complete::ROUTE, [Complete::TOKEN_PARAM => $token]);
    }

    /**
     * Get the provider of the re-authentication: that of the SSO login, or the first provider of the user.
     *
     * @param User $user
     * @throws LoginException When no provider links the user
     * @throws LocalizedException
     */
    private function getProviderId(User $user): int
    {
        $providerId = $this->ssoSession->getProviderId() ?? $this->managedUser->getProviderIds($user)[0] ?? null;
        if ($providerId === null) {
            throw new LoginException('No identity provider links this admin user.');
        }

        return $providerId;
    }
}

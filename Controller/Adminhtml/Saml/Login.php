<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Saml;

use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\RequestStarter;

/**
 * Starts an SSO login: sends the browser to the identity provider with an AuthnRequest.
 *
 * The action does not extend the admin action class, because its authentication plugin shows the login form to a user
 * who is not logged in.
 *
 */
class Login implements HttpGetActionInterface, CsrfAwareActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirectFactory
     * @param ProviderRepositoryInterface $providerRepository
     * @param RequestStarter $requestStarter
     * @param AuthSession $authSession
     * @param BackendHelper $backendHelper
     * @param MessageManager $messageManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly RequestStarter $requestStarter,
        private readonly AuthSession $authSession,
        private readonly BackendHelper $backendHelper,
        private readonly MessageManager $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Redirect to the identity provider.
     */
    #[\Override]
    public function execute(): Redirect
    {
        $redirect = $this->redirectFactory->create();
        if ($this->authSession->isLoggedIn()) {
            return $redirect->setUrl($this->backendHelper->getHomePageUrl());
        }

        try {
            $provider = $this->providerRepository->getByCode((string)$this->request->getParam(Endpoints::CODE_PARAM));

            return $redirect->setUrl($this->requestStarter->start($provider));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('The single sign-on provider does not exist.'));
        } catch (LoginException | LocalizedException $exception) {
            $this->logger->warning('The SSO login cannot start.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(
                __('Single sign-on is not available. Contact your administrator.')
            );
        }

        return $redirect->setUrl($this->backendHelper->getHomePageUrl());
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Accept the request: a GET that only starts a login needs no form key.
     *
     * @param RequestInterface $request
     */
    #[\Override]
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}

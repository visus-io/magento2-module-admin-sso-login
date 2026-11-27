<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Saml;

use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\TestResult;
use Visus\AdminSsoLogin\Controller\Adminhtml\Reauth\Complete as ReauthComplete;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\AssertionConsumer;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\ProviderTester;
use Visus\AdminSsoLogin\Service\Sso\Reauthenticator;
use Visus\AdminSsoLogin\Service\Sso\ReauthResult;
use Visus\AdminSsoLogin\Service\Sso\ReauthResultStore;
use Visus\AdminSsoLogin\Service\Sso\RequestCookie;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Service\Sso\RequestPurposeResolver;
use Visus\AdminSsoLogin\Service\Sso\SessionCookieGuard;
use Visus\AdminSsoLogin\Service\Sso\TestResult as ProviderTestResult;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;

/**
 * Assertion consumer service: receives the SAML response that the identity provider posts, and logs the user in.
 *
 * The action does not extend the admin action class. The authentication plugin of that class shows the login form to a
 * user who is not logged in. The response has no form key: its signature and the request cookie protect it. The
 * action ignores the posted RelayState, so it never redirects to a URL from the response.
 *
 * The browser does not send the SameSite=Lax admin session cookie from the site of the IdP. Thus Magento starts a new,
 * empty admin session for the POST. Only a successful login keeps the cookie of that session. All other responses
 * remove it, so a page of another site that posts to the ACS cannot log out an admin. For this reason, a failed login
 * cannot keep its error in the session. The login form shows the error from the error parameter of the redirect.
 *
 * The response to a test of the provider logs nobody in. The action keeps the result and sends the browser to the
 * result page, which the admin session of the tester protects. The response removes the cookie of the new admin session
 * that Magento started for the POST, because that cookie can log out the tester.
 *
 * The response to a re-authentication also logs nobody in. The action keeps the result of the identity verification and
 * sends the browser to the completion page, which the admin session of the user protects. The response removes the new
 * admin session cookie in the same way.
 *
 */
class Acs implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public const string RESPONSE_PARAM = 'SAMLResponse';
    public const string ERROR_PARAM = 'sso_error';

    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirectFactory
     * @param AssertionConsumer $assertionConsumer
     * @param RequestCookie $requestCookie
     * @param BackendHelper $backendHelper
     * @param LoggerInterface $logger
     * @param AuthnRequestRepositoryInterface $authnRequestRepository
     * @param ProviderTester $providerTester
     * @param TestResultStore $testResultStore
     * @param BackendUrl $backendUrl
     * @param SessionCookieGuard $sessionCookieGuard
     * @param Reauthenticator $reauthenticator
     * @param ReauthResultStore $reauthResultStore
     * @param RequestPurposeResolver $requestPurposeResolver
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly AssertionConsumer $assertionConsumer,
        private readonly RequestCookie $requestCookie,
        private readonly BackendHelper $backendHelper,
        private readonly LoggerInterface $logger,
        private readonly AuthnRequestRepositoryInterface $authnRequestRepository,
        private readonly ProviderTester $providerTester,
        private readonly TestResultStore $testResultStore,
        private readonly BackendUrl $backendUrl,
        private readonly SessionCookieGuard $sessionCookieGuard,
        private readonly Reauthenticator $reauthenticator,
        private readonly ReauthResultStore $reauthResultStore,
        private readonly RequestPurposeResolver $requestPurposeResolver
    ) {
    }

    /**
     * Consume the response as its request asks: a login, a test or a re-authentication.
     */
    #[\Override]
    public function execute(): Redirect
    {
        $requestId = $this->requestCookie->get();
        $request = $this->getAuthnRequest($requestId);
        $this->deleteRequestCookie();

        return match ($request === null ? RequestPurpose::Login : $this->requestPurposeResolver->resolve($request)) {
            RequestPurpose::Login => $this->login($requestId),
            RequestPurpose::Test => $this->test((string)$requestId, (int)$request?->getTestAdminUserId()),
            RequestPurpose::Reauth => $this->reauth((string)$requestId, (int)$request?->getReauthAdminUserId()),
        };
    }

    /**
     * Log the user in, and go to the admin.
     *
     * A failed login keeps the admin session of the browser, and goes to the admin with the error parameter.
     *
     * @param string|null $requestId
     */
    private function login(?string $requestId): Redirect
    {
        $url = $this->backendHelper->getHomePageUrl();

        try {
            $this->assertionConsumer->consume(
                (string)$this->request->getParam(Endpoints::CODE_PARAM),
                (string)$this->request->getPost(self::RESPONSE_PARAM),
                $requestId
            );
        } catch (Throwable $exception) {
            if (!$exception instanceof LoginException) {
                $this->logger->error('The SSO login failed.', ['exception' => $exception]);
            }

            $this->sessionCookieGuard->keepBrowserSession();
            $url .= (str_contains($url, '?') ? '&' : '?') . self::ERROR_PARAM . '=1';
        }

        // 303: the browser follows the redirect with a GET.
        return $this->redirectFactory->create()->setUrl($url)->setHttpResponseCode(303);
    }

    /**
     * Test the provider, and go to the result page.
     *
     * @param string $requestId
     * @param int $testerId
     */
    private function test(string $requestId, int $testerId): Redirect
    {
        try {
            $result = $this->providerTester->test(
                (string)$this->request->getParam(Endpoints::CODE_PARAM),
                (string)$this->request->getPost(self::RESPONSE_PARAM),
                $requestId,
                $testerId
            );
        } catch (Throwable $exception) {
            $this->logger->error('The SSO test failed.', ['exception' => $exception]);
            $result = new ProviderTestResult($testerId, null, null, 'The test failed. See the system log.');
        }

        $url = $this->backendUrl->getUrl(
            TestResult::ROUTE,
            [TestResult::TOKEN_PARAM => $this->testResultStore->save($result), '_nosecret' => true]
        );
        $this->sessionCookieGuard->keepBrowserSession();

        return $this->redirectFactory->create()->setUrl($url)->setHttpResponseCode(303);
    }

    /**
     * Verify the identity of a logged in admin user again, and go to the completion page.
     *
     * @param string $requestId
     * @param int $adminUserId
     */
    private function reauth(string $requestId, int $adminUserId): Redirect
    {
        try {
            $result = $this->reauthenticator->verify(
                (string)$this->request->getParam(Endpoints::CODE_PARAM),
                (string)$this->request->getPost(self::RESPONSE_PARAM),
                $requestId,
                $adminUserId
            );
        } catch (Throwable $exception) {
            $this->logger->error('The SSO re-authentication failed.', ['exception' => $exception]);
            $result = new ReauthResult(
                $adminUserId,
                null,
                false,
                failureReason: 'The re-authentication failed. See the system log.'
            );
        }

        $url = $this->backendUrl->getUrl(
            ReauthComplete::ROUTE,
            [ReauthComplete::TOKEN_PARAM => $this->reauthResultStore->save($result), '_nosecret' => true]
        );
        $this->sessionCookieGuard->keepBrowserSession();

        return $this->redirectFactory->create()->setUrl($url)->setHttpResponseCode(303);
    }

    /**
     * Delete the request cookie: each request takes one response.
     *
     * The response also consumes the request, so a request that keeps its cookie cannot receive a second response.
     */
    private function deleteRequestCookie(): void
    {
        try {
            $this->requestCookie->delete();
        } catch (Throwable $exception) {
            $this->logger->error('The module cannot delete the SSO request cookie.', ['exception' => $exception]);
        }
    }

    /**
     * Get the request of this browser.
     *
     * @param string|null $requestId
     * @return AuthnRequestInterface|null Null when there is none, or when it is unknown
     */
    private function getAuthnRequest(?string $requestId): ?AuthnRequestInterface
    {
        if ($requestId === null) {
            return null;
        }

        try {
            return $this->authnRequestRepository->get($requestId);
        } catch (NoSuchEntityException) {
            return null;
        }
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
     * Accept the request: the IdP posts it from another site, without a form key.
     *
     * @param RequestInterface $request
     */
    #[\Override]
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}

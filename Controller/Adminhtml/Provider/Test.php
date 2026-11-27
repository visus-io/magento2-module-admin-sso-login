<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Service\Sso\RequestStarter;
use Visus\AdminSsoLogin\Service\Sso\TestResult as Result;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;

/**
 * Starts a test of an identity provider, in the popup of the provider form.
 *
 * The test sends the admin to the IdP with a test request, which logs nobody in. The ACS sends the response to the
 * result page. The test uses the saved settings of the provider, and it also works for an inactive provider. A test
 * that cannot start goes to the result page immediately, with the reason.
 */
class Test extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_test';

    /**
     * @param Context $context
     * @param ProviderRepositoryInterface $providerRepository
     * @param RequestStarter $requestStarter
     * @param TestResultStore $testResultStore
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly RequestStarter $requestStarter,
        private readonly TestResultStore $testResultStore,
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
        $testerId = (int)$this->_auth->getUser()->getId();
        $provider = null;

        try {
            $provider = $this->providerRepository->getById((int)$this->getRequest()->getParam('provider_id'));

            return $redirect->setUrl($this->requestStarter->start($provider, RequestPurpose::Test, $testerId));
        } catch (NoSuchEntityException) {
            $reason = 'The identity provider does not exist.';
        } catch (LoginException | LocalizedException $exception) {
            $reason = 'The test cannot start: ' . $exception->getMessage();
        } catch (Throwable $exception) {
            $this->logger->error('The SSO test cannot start.', ['exception' => $exception]);
            $reason = 'The test cannot start. See the system log.';
        }

        $token = $this->testResultStore->save(new Result(
            $testerId,
            $provider === null ? null : (int)$provider->getProviderId(),
            $provider?->getName(),
            $reason
        ));

        return $redirect->setPath(TestResult::ROUTE, [TestResult::TOKEN_PARAM => $token]);
    }
}

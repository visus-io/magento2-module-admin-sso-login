<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;

/**
 * Result page of a test of an identity provider, in the popup of the provider form.
 *
 * The page gives the result to the provider form, which shows it. Only the admin user who started the test receives the
 * result, and only one time. The ACS links to this page without the admin session, so the URL has no secret key. The
 * page changes nothing, and the token of the result protects it.
 */
class TestResult extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_test';
    public const string ROUTE = 'visus_sso/provider/testResult';
    public const string TOKEN_PARAM = 'token';

    /**
     * @param Context $context
     * @param TestResultStore $testResultStore
     */
    public function __construct(
        Context $context,
        private readonly TestResultStore $testResultStore
    ) {
        parent::__construct($context);
    }

    /**
     * Show the result.
     */
    #[\Override]
    public function execute(): Page
    {
        $result = $this->testResultStore->take(
            (string)$this->getRequest()->getParam(self::TOKEN_PARAM),
            (int)$this->_auth->getUser()->getId()
        );

        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->getConfig()->getTitle()->prepend(__('Identity Provider Test'));
        $page->getLayout()->getBlock('visus_sso.provider.test_result')?->setData('result', $result ?? [
            'success' => false,
            'verified' => false,
            'failure_reason' => 'The test result has expired, was already shown, or belongs to another admin user.',
        ]);
        $page->setHeader('Cache-Control', 'no-store', true);

        return $page;
    }

    /**
     * Accept the URL without a secret key: the ACS links here without the admin session.
     */
    #[\Override]
    public function _processUrlKeys(): bool
    {
        return true;
    }
}

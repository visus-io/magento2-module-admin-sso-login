<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Reauth;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Service\Sso\ReauthResult;
use Visus\AdminSsoLogin\Service\Sso\ReauthResultStore;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;

/**
 * Completion page of a re-authentication, in the popup of the identity verification button.
 *
 * A verified result gives the admin session its proof of a recent identity verification. The next identity check uses
 * up this proof. A session that logged in with a phishing-resistant method also needs a phishing-resistant
 * re-authentication. The page then tells the form if the user is verified. Only the admin user who started the
 * re-authentication receives the result, and only one time. The ACS links to this page without the admin session, so
 * the URL has no secret key. The token of the result protects the page.
 */
class Complete extends Action implements HttpGetActionInterface
{
    public const string ADMIN_RESOURCE = 'Magento_Backend::admin';
    public const string ROUTE = 'visus_sso/reauth/complete';
    public const string TOKEN_PARAM = 'token';

    /**
     * @param Context $context
     * @param ReauthResultStore $reauthResultStore
     * @param Reauth $reauth
     * @param SsoSession $ssoSession
     */
    public function __construct(
        Context $context,
        private readonly ReauthResultStore $reauthResultStore,
        private readonly Reauth $reauth,
        private readonly SsoSession $ssoSession
    ) {
        parent::__construct($context);
    }

    /**
     * Record the result, and show it.
     */
    #[\Override]
    public function execute(): Page
    {
        $result = $this->reauthResultStore->take(
            (string)$this->getRequest()->getParam(self::TOKEN_PARAM),
            (int)$this->_auth->getUser()->getId()
        );
        $reason = $this->getRefusal($result);
        if ($reason === null) {
            $this->reauth->markVerified();
        }

        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->getConfig()->getTitle()->prepend(__('Identity Verification'));
        $page->getLayout()->getBlock('visus_sso.reauth.complete')?->setData('result', [
            'verified' => $reason === null,
            'message' => $reason === null
                ? (string)__('Your identity is verified.')
                : (string)__('The module cannot verify your identity: %1', $reason),
        ]);
        $page->setHeader('Cache-Control', 'no-store', true);

        return $page;
    }

    /**
     * Get why the result does not verify the user.
     *
     * @param ReauthResult|null $result
     * @return string|null Null when the user is verified
     */
    private function getRefusal(?ReauthResult $result): ?string
    {
        return match (true) {
            $result === null
                => 'The result has expired, was already used, or belongs to another admin user.',
            !$result->isVerified => (string)$result->failureReason,
            $this->ssoSession->isPhishingResistant() && !$result->isPhishingResistant
                => 'You logged in with a phishing-resistant method, so you must verify your identity with one too.',
            default => null,
        };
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

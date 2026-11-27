<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;

/**
 * Revokes all admin API tokens of the logged in admin user.
 *
 * A revocation only removes access, so the user does not verify their identity first.
 */
class Revoke extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token';
    public const string ROUTE = 'visus_sso/apitoken/revoke';

    /**
     * @param Context $context
     * @param TokenIssuer $tokenIssuer
     */
    public function __construct(
        Context $context,
        private readonly TokenIssuer $tokenIssuer
    ) {
        parent::__construct($context);
    }

    /**
     * Revoke the tokens, and go back to the API Tokens page.
     */
    #[\Override]
    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        /** @var User $user */
        $user = $this->_auth->getUser();

        try {
            $this->tokenIssuer->revokeAll($user);
            $this->messageManager->addSuccessMessage(__('You revoked all your API tokens.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect->setPath(Index::ROUTE);
    }
}

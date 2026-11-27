<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiTokens;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;

/**
 * Revokes all admin API tokens of one admin user, from a row of the grid.
 */
class Revoke extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token_revoke';
    public const string ROUTE = 'visus_sso/apitokens/revoke';
    public const string USER_PARAM = 'user_id';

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
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Redirect
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $resultRedirect->setPath(Index::ROUTE);

        $userId = (int)$this->getRequest()->getParam(self::USER_PARAM);
        if ($userId <= 0) {
            $this->messageManager->addErrorMessage(__('We cannot find the admin user of the tokens.'));

            return $resultRedirect;
        }

        try {
            $this->tokenIssuer->revokeAllFor($userId);
            $this->messageManager->addSuccessMessage(__('You revoked the API tokens of the admin user.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect;
    }
}

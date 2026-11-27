<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiTokens;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken\Grid\CollectionFactory;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;

/**
 * Revokes all admin API tokens of the users of the tokens that the admin selected in the grid.
 *
 * Magento revokes the tokens of a user, not one token. A revocation only removes access, so the admin does not verify
 * their identity first.
 */
class MassRevoke extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token_revoke';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param TokenIssuer $tokenIssuer
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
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

        try {
            $userIds = array_unique(array_map(
                static fn ($token): int => (int)$token->getData('admin_user_id'),
                $this->filter->getCollection($this->collectionFactory->create())->getItems()
            ));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect;
        }

        $revoked = 0;
        foreach ($userIds as $userId) {
            try {
                $this->tokenIssuer->revokeAllFor($userId);
                $revoked++;
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
            }
        }

        if ($revoked) {
            $this->messageManager->addSuccessMessage(__('You revoked the API tokens of %1 user(s).', $revoked));
        }

        return $resultRedirect;
    }
}

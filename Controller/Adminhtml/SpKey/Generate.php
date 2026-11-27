<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\SpKey;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\KeyManager;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Generate a service provider key pair.
 *
 * The admin verifies their identity first: the keys sign the requests to the identity providers and decrypt their
 * assertions.
 */
class Generate extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @param Context $context
     * @param KeyManager $keyManager
     * @param IdentityVerification $identityVerification
     */
    public function __construct(
        Context $context,
        private readonly KeyManager $keyManager,
        private readonly IdentityVerification $identityVerification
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

        try {
            $this->identityVerification->verify($this->getRequest());
            $key = $this->keyManager->generate();
            $this->messageManager->addSuccessMessage(__(
                'You generated service provider key %1. Give its certificate to the identity providers.',
                $key->getKeyId()
            ));

            return $resultRedirect->setPath('*/*/edit', ['key_id' => $key->getKeyId()]);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $resultRedirect->setPath('*/*/');
    }
}

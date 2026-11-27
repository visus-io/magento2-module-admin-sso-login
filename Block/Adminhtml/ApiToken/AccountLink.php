<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\ApiToken;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken\Index;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Link of My Account to the API Tokens page, for an admin user that single sign-on manages.
 */
class AccountLink extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::api-token/account-link.phtml';

    /**
     * @param Context $context
     * @param Config $config
     * @param IdentityVerification $identityVerification
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly IdentityVerification $identityVerification,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get the URL of the API Tokens page.
     */
    public function getPageUrl(): string
    {
        return $this->getUrl(Index::ROUTE);
    }

    /**
     * Show the link only when the user can use the page.
     */
    #[\Override]
    protected function _toHtml(): string
    {
        if (!$this->config->isApiTokenEnabled()
            || !$this->_authorization->isAllowed(Index::ADMIN_RESOURCE)
            || !$this->identityVerification->isManaged()
        ) {
            return '';
        }

        return parent::_toHtml();
    }
}

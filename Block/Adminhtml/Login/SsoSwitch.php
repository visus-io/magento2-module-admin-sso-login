<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Login;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Visus\AdminSsoLogin\Controller\Adminhtml\Saml\Acs;

/**
 * Turns the admin login form into a single sign-on form when the username is an email address of an SSO domain.
 *
 * The block also shows the error of a failed SSO login, which the ACS cannot keep in the admin session.
 */
class SsoSwitch extends Template
{
    public const string LOOKUP_ROUTE = 'visus_sso/saml/lookup';

    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::login/sso-switch.phtml';

    /**
     * @param Context $context
     * @param JsonHexTag $json
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly JsonHexTag $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Tell if the login form follows a failed SSO login.
     */
    public function hasLoginError(): bool
    {
        return $this->getRequest()->getParam(Acs::ERROR_PARAM) !== null;
    }

    /**
     * Get the x-magento-init configuration of the login form.
     */
    public function getInitJson(): string
    {
        return (string)$this->json->serialize([
            '#login-form' => [
                'Visus_AdminSsoLogin/js/login/sso-switch' => [
                    'lookupUrl' => $this->getUrl(self::LOOKUP_ROUTE, ['_nosecret' => true]),
                ],
            ],
        ]);
    }
}

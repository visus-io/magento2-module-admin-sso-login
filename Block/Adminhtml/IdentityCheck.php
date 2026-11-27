<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;

/**
 * Gives the settings of the logged in admin user to the identity check of the provider, domain and service provider key
 * pages. The settings tell if the user verifies their identity with a password or again at the identity provider.
 */
class IdentityCheck extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::identity-check.phtml';

    /**
     * @param Context $context
     * @param IdentityVerification $identityVerification
     * @param JsonHexTag $json
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly IdentityVerification $identityVerification,
        private readonly JsonHexTag $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get the x-magento-init configuration of the identity check.
     */
    public function getInitJson(): string
    {
        $isManaged = $this->identityVerification->isManaged();

        return (string)$this->json->serialize([
            '*' => [
                'Visus_AdminSsoLogin/js/identity-check' => [
                    'managed' => $isManaged,
                    'reauthUrl' => $isManaged ? $this->identityVerification->getReauthUrl() : '',
                ],
            ],
        ]);
    }
}

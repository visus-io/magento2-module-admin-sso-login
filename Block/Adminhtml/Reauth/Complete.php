<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Reauth;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Serialize\Serializer\JsonHexTag;

/**
 * Completion page of a re-authentication. It gives the result to the script of the popup.
 */
class Complete extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::reauth/complete.phtml';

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
     * Get the message of the result.
     */
    public function getMessage(): string
    {
        $result = $this->getData('result');

        return is_array($result) ? (string)($result['message'] ?? '') : '';
    }

    /**
     * Get the x-magento-init configuration of the page.
     */
    public function getInitJson(): string
    {
        $result = $this->getData('result');

        return (string)$this->json->serialize([
            '#visus-sso-reauth-complete' => [
                'Visus_AdminSsoLogin/js/reauth/complete' => [
                    'result' => is_array($result) ? $result : ['verified' => false, 'message' => ''],
                ],
            ],
        ]);
    }
}

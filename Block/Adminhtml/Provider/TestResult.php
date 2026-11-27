<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Provider;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Serialize\Serializer\JsonHexTag;

/**
 * Result page of a test of an identity provider. It gives the result to the script of the popup.
 */
class TestResult extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::provider/test-result.phtml';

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
     * Get the x-magento-init configuration of the page.
     */
    public function getInitJson(): string
    {
        $result = $this->getData('result');

        return (string)$this->json->serialize([
            '#visus-sso-test-result' => [
                'Visus_AdminSsoLogin/js/provider/test-result' => [
                    'result' => is_array($result) ? $result : [],
                ],
            ],
        ]);
    }
}

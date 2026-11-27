<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\Component\MassAction;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Action;
use Visus\AdminSsoLogin\Controller\Adminhtml\ApiTokens\MassRevoke;

/**
 * Revoke mass action of the API token grid, which only an admin who may revoke tokens sees.
 */
class RevokeApiTokens extends Action
{
    /**
     * @param ContextInterface $context
     * @param AuthorizationInterface $authorization
     * @param array<string,mixed> $components
     * @param array<string,mixed> $data
     * @param array<mixed>|\JsonSerializable|null $actions
     */
    public function __construct(
        ContextInterface $context,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = [],
        $actions = null
    ) {
        parent::__construct($context, $components, $data, $actions);
    }

    /**
     * Disable the action for an admin who may not revoke tokens.
     */
    #[\Override]
    public function prepare(): void
    {
        parent::prepare();

        if (!$this->authorization->isAllowed(MassRevoke::ADMIN_RESOURCE)) {
            $this->setData('config', array_replace($this->getConfiguration(), ['actionDisable' => true]));
        }
    }
}

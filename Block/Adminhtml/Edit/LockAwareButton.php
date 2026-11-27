<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml\Edit;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Hides a button of an edit form when the record controls the SSO login of the admin, who may only view it.
 */
readonly class LockAwareButton implements ButtonProviderInterface
{
    /**
     * @param RequestInterface $request
     * @param OwnSsoRecords $ownSsoRecords
     * @param ButtonProviderInterface $button The button that the admin may use on other records
     * @param string $idParam The request parameter that holds the record ID
     * @param string $lockType OwnSsoRecords::DOMAIN or OwnSsoRecords::PROVIDER
     */
    public function __construct(
        private RequestInterface $request,
        private OwnSsoRecords $ownSsoRecords,
        private ButtonProviderInterface $button,
        private string $idParam,
        private string $lockType
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getButtonData(): array
    {
        if ($this->ownSsoRecords->isLocked($this->lockType, (int)$this->request->getParam($this->idParam))) {
            return [];
        }

        return $this->button->getButtonData();
    }
}

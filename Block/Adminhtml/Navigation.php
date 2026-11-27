<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Phrase;
use Visus\AdminSsoLogin\Service\Navigation as NavigationModel;

/**
 * Side navigation of the single sign-on pages, in the style of the one of the configuration.
 */
class Navigation extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Visus_AdminSsoLogin::navigation.phtml';

    /**
     * @param Context $context
     * @param NavigationModel $navigation
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly NavigationModel $navigation,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get the groups and items the admin user may see, with their URL and active state.
     *
     * @return array<int,array{label:Phrase,active:bool,items:array<int,array{label:Phrase,url:string,active:bool}>}>
     */
    public function getNavGroups(): array
    {
        $controller = $this->getRequest()->getControllerName();
        $groups = [];
        foreach ($this->navigation->getGroups() as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (!$this->_authorization->isAllowed($item['resource'])) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'url' => $this->getUrl($item['path'], $item['params']),
                    'active' => $item['controller'] !== null && $item['controller'] === $controller,
                ];
            }

            if ($items) {
                $groups[] = [
                    'label' => $group['label'],
                    'active' => in_array(true, array_column($items, 'active'), true),
                    'items' => $items,
                ];
            }
        }

        return $groups;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;

/**
 * Edit, delete and other links of a grid row.
 *
 * Each link is there only for an admin who may use its action. The delete link sends a POST request, and the other
 * links open their page.
 *
 * The admin may only view a row that controls their own SSO login: its edit link is a view link, and it has no delete
 * link.
 *
 * The confirmation shows the label of the row as escaped text. The grid renders the confirmation as HTML, and it
 * evaluates the "${ }" templates in it many times. Thus the label is never a template, and the confirmation disables
 * the template evaluation.
 *
 * A delete that needs the identity of the admin asks for it in the confirmation. The identity check of the grid shows
 * the message as text, so its message holds the label as it is.
 */
class RowActions extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param AuthorizationInterface $authorization
     * @param Escaper $escaper
     * @param OwnSsoRecords $ownSsoRecords
     * @param string $idField The column, and the request parameter, of the row ID
     * @param string $routePrefix The route without the action, for example "visus_sso/provider"
     * @param string $editResource The ACL resource of the edit action
     * @param string $deleteResource The ACL resource of the delete action
     * @param string $labelField The column that names the row in the delete confirmation
     * @param array<string,array{action:string,label:string,resource:string}> $links More links, between the edit
     *     and delete links, by name: the action of the route prefix, the label in English, and the ACL resource
     * @param string $lockType OwnSsoRecords::DOMAIN or OwnSsoRecords::PROVIDER for rows that the lock applies to
     * @param bool $isIdentityChecked True if the admin verifies their identity in the delete confirmation
     * @param array<string,mixed> $components
     * @param array<string,mixed> $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly AuthorizationInterface $authorization,
        private readonly Escaper $escaper,
        private readonly OwnSsoRecords $ownSsoRecords,
        private readonly string $idField,
        private readonly string $routePrefix,
        private readonly string $editResource,
        private readonly string $deleteResource,
        private readonly string $labelField,
        private readonly array $links = [],
        private readonly string $lockType = '',
        private readonly bool $isIdentityChecked = false,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritDoc
     *
     * @param array<string,mixed> $dataSource
     * @return array<string,mixed>
     */
    #[\Override]
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $canEdit = $this->authorization->isAllowed($this->editResource);
        $canDelete = $this->authorization->isAllowed($this->deleteResource);
        $links = array_filter(
            $this->links,
            fn (array $link): bool => $this->authorization->isAllowed($link['resource'])
        );

        $lockedIds = $this->lockType !== '' ? $this->ownSsoRecords->getLockedIds($this->lockType) : [];
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            $id = $item[$this->idField] ?? null;
            if ($id === null) {
                continue;
            }

            $params = [$this->idField => $id];
            $isLocked = in_array((int)$id, $lockedIds, true);
            if ($canEdit) {
                $item[$name]['edit'] = [
                    'href' => $this->urlBuilder->getUrl($this->routePrefix . '/edit', $params),
                    'label' => $isLocked ? __('View') : __('Edit'),
                ];
            }

            foreach ($links as $linkName => $link) {
                $item[$name][$linkName] = [
                    'href' => $this->urlBuilder->getUrl($this->routePrefix . '/' . $link['action'], $params),
                    'label' => __($link['label']),
                ];
            }

            if ($canDelete && !$isLocked) {
                $rawLabel = (string)($item[$this->labelField] ?? $id);
                $label = $this->escaper->escapeHtml($rawLabel);
                $item[$name]['delete'] = [
                    'href' => $this->urlBuilder->getUrl($this->routePrefix . '/delete', $params),
                    'label' => __('Delete'),
                    'confirm' => [
                        'title' => __('Delete "%1"', $label),
                        'message' => __(
                            'Are you sure you want to delete "%1"?',
                            $this->isIdentityChecked ? $rawLabel : $label
                        ),
                        '__disableTmpl' => true,
                    ],
                    'post' => true,
                ];
                if ($this->isIdentityChecked) {
                    $item[$name]['delete']['identityCheck'] = true;
                }
            }
        }

        return $dataSource;
    }
}

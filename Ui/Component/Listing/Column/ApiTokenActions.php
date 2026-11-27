<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Visus\AdminSsoLogin\Controller\Adminhtml\ApiTokens\Revoke;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken\Grid\Collection;

/**
 * Action of a row of the API token grid: revoke all tokens of the user of the row, for an admin who may revoke.
 */
class ApiTokenActions extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param AuthorizationInterface $authorization
     * @param Escaper $escaper
     * @param array<string,mixed> $components
     * @param array<string,mixed> $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly AuthorizationInterface $authorization,
        private readonly Escaper $escaper,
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
        if (!isset($dataSource['data']['items']) || !$this->authorization->isAllowed(Revoke::ADMIN_RESOURCE)) {
            return $dataSource;
        }

        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            $userId = $item['admin_user_id'] ?? null;
            if ($userId === null) {
                continue;
            }

            $email = $this->escaper->escapeHtml((string)($item[Collection::ADMIN_EMAIL] ?? $userId));
            $item[$name]['revoke'] = [
                'href' => $this->urlBuilder->getUrl(Revoke::ROUTE, [Revoke::USER_PARAM => $userId]),
                'label' => __('Revoke All For User'),
                'confirm' => [
                    'title' => __('Revoke API Tokens Of "%1"', $email),
                    'message' => __(
                        'All admin API tokens of "%1" stop working, also the tokens that the user got another way.',
                        $email
                    ),
                    '__disableTmpl' => true,
                ],
                'post' => true,
            ];
        }

        return $dataSource;
    }
}

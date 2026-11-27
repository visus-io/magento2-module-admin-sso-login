<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Framework\View\Element\UiComponentFactory;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;
use Visus\AdminSsoLogin\Ui\Component\Listing\Column\RowActions;

class RowActionsTest extends TestCase
{
    public function testPrepareDataSourceAddsEditAndPostDeleteLinks(): void
    {
        $result = $this->createColumn(true, true)->prepareDataSource($this->dataSource());

        $actions = $result['data']['items'][0]['actions'];
        $this->assertSame('url:visus_sso/provider/edit:5', $actions['edit']['href']);
        $this->assertSame('url:visus_sso/provider/delete:5', $actions['delete']['href']);
        $this->assertTrue($actions['delete']['post']);
        $this->assertSame('Delete "Okta"', (string)$actions['delete']['confirm']['title']);
        $this->assertTrue($actions['delete']['confirm']['__disableTmpl']);
    }

    public function testPrepareDataSourceEscapesTheLabelAndDisablesTemplates(): void
    {
        $dataSource = ['data' => ['items' => [['provider_id' => 5, 'name' => '${ alert(1) }<img src=x>']]]];
        $result = $this->createColumn(true, true)->prepareDataSource($dataSource);

        $confirm = $result['data']['items'][0]['actions']['delete']['confirm'];
        $this->assertSame(
            'Are you sure you want to delete "${ alert(1) }&lt;img src=x&gt;"?',
            (string)$confirm['message']
        );
        $this->assertStringNotContainsString('$.$data', (string)$confirm['title']);
        $this->assertTrue($confirm['__disableTmpl']);
    }

    public function testPrepareDataSourceHidesLinksThatTheAdminMayNotUse(): void
    {
        $result = $this->createColumn(true, false)->prepareDataSource($this->dataSource());

        $actions = $result['data']['items'][0]['actions'];
        $this->assertArrayHasKey('edit', $actions);
        $this->assertArrayNotHasKey('delete', $actions);

        $result = $this->createColumn(false, false)->prepareDataSource($this->dataSource());
        $this->assertArrayNotHasKey('actions', $result['data']['items'][0]);
    }

    public function testPrepareDataSourceAddsLinksBetweenEditAndDelete(): void
    {
        $result = $this->createColumn(true, true, true)->prepareDataSource($this->dataSource());

        $actions = $result['data']['items'][0]['actions'];
        $this->assertSame(['edit', 'download', 'delete'], array_keys($actions));
        $this->assertSame('url:visus_sso/provider/downloadThing:5', $actions['download']['href']);
        $this->assertSame('Download', (string)$actions['download']['label']);
        $this->assertArrayNotHasKey('post', $actions['download']);
    }

    public function testPrepareDataSourceHidesLinksWithoutPermission(): void
    {
        $result = $this->createColumn(true, true, false)->prepareDataSource($this->dataSource());

        $this->assertArrayNotHasKey('download', $result['data']['items'][0]['actions']);
    }

    public function testPrepareDataSourceKeepsDataWithoutItems(): void
    {
        $this->assertSame(['data' => []], $this->createColumn(true, true)->prepareDataSource(['data' => []]));
    }

    /**
     * @return array<string,mixed>
     */
    private function dataSource(): array
    {
        return ['data' => ['items' => [['provider_id' => 5, 'name' => 'Okta']]]];
    }

    /**
     * Create the column for an admin with the given permissions.
     *
     * @param bool $canEdit
     * @param bool $canDelete
     * @param bool|null $canDownload True if the admin may use the extra link, or null for a column without one
     */
    private function createColumn(bool $canEdit, bool $canDelete, ?bool $canDownload = null): RowActions
    {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getProcessor')->willReturn($this->createStub(Processor::class));

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => 'url:' . $route . ':' . $params['provider_id']
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([
            ['Visus_AdminSsoLogin::provider_save', null, $canEdit],
            ['Visus_AdminSsoLogin::provider_delete', null, $canDelete],
            ['Visus_AdminSsoLogin::provider', null, (bool)$canDownload],
        ]);
        $links = $canDownload === null ? [] : [
            'download' => [
                'action' => 'downloadThing',
                'label' => 'Download',
                'resource' => 'Visus_AdminSsoLogin::provider',
            ],
        ];

        return new RowActions(
            $context,
            $this->createStub(UiComponentFactory::class),
            $urlBuilder,
            $authorization,
            new Escaper(),
            $this->createStub(OwnSsoRecords::class),
            'provider_id',
            'visus_sso/provider',
            'Visus_AdminSsoLogin::provider_save',
            'Visus_AdminSsoLogin::provider_delete',
            'name',
            $links,
            '',
            false,
            [],
            ['name' => 'actions']
        );
    }
}

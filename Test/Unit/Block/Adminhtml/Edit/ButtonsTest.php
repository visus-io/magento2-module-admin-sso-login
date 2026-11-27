<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Block\Adminhtml\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Block\Adminhtml\Edit\ActionButton;
use Visus\AdminSsoLogin\Block\Adminhtml\Edit\DeleteButton;
use Visus\AdminSsoLogin\Block\Adminhtml\Edit\ModalButton;
use Visus\AdminSsoLogin\Block\Adminhtml\Provider\TestButton;

/**
 * Unit tests of the DeleteButton, ActionButton, ModalButton and provider TestButton classes.
 */
class ButtonsTest extends TestCase
{
    /**
     * @var RequestInterface&Stub|RequestInterface&MockObject
     */
    private RequestInterface $request;

    /**
     * @var AuthorizationInterface&Stub|AuthorizationInterface&MockObject
     */
    private AuthorizationInterface $authorization;

    /**
     * @var Context&Stub
     */
    private Stub $context;

    #[\Override]
    protected function setUp(): void
    {
        $this->request = $this->createStub(RequestInterface::class);
        $this->authorization = $this->createStub(AuthorizationInterface::class);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, ?array $params = null): string => 'https://admin/' . $route
                . ($params ? '/id/' . reset($params) : '')
        );
        $this->context = $this->createStub(Context::class);
        // A test can replace the request with a mock, so look it up on each call.
        $this->context->method('getRequest')->willReturnCallback(fn (): RequestInterface => $this->request);
        $this->context->method('getUrlBuilder')->willReturn($urlBuilder);
        $this->context->method('getEscaper')->willReturn(new Escaper());
    }

    public function testDeleteButtonPostsAfterConfirmation(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->request->method('getParam')->with('provider_id')->willReturn('5');
        $this->authorization->method('isAllowed')->with('Visus_AdminSsoLogin::provider_delete')->willReturn(true);

        $data = $this->createDeleteButton()->getButtonData();

        $this->assertSame(
            "deleteConfirm('Delete\\u0020it\\u003F', 'https\\u003A\\u002F\\u002Fadmin\\u002F\\u002A\\u002F\\u002A"
            . "\\u002Fdelete\\u002Fid\\u002F5', {\"data\": {}})",
            $data['on_click']
        );
    }

    public function testDeleteButtonWithIdentityCheckAsksForIdentity(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->request->method('getParam')->with('provider_id')->willReturn('5');
        $this->authorization->method('isAllowed')->willReturn(true);

        $data = new DeleteButton(
            $this->context,
            $this->authorization,
            'provider_id',
            'Visus_AdminSsoLogin::provider_delete',
            'Delete it?',
            true
        )->getButtonData();

        $this->assertSame('', $data['on_click']);
        $this->assertSame(
            ['url' => 'https://admin/*/*/delete/id/5', 'title' => 'Delete', 'message' => 'Delete it?'],
            $data['data_attribute']['mage-init']['Visus_AdminSsoLogin/js/identity-check-button']
        );
    }

    /**
     * @return array<string,array{string|null,bool}>
     */
    public static function missingDeleteButtonProvider(): array
    {
        return [
            'new record' => [null, true],
            'no permission' => ['5', false],
        ];
    }

    /**
     * @param string|null $recordId
     * @param bool $isAllowed
     */
    #[DataProvider('missingDeleteButtonProvider')]
    public function testDeleteButtonIsMissing(?string $recordId, bool $isAllowed): void
    {
        $this->request->method('getParam')->willReturn($recordId);
        $this->authorization->method('isAllowed')->willReturn($isAllowed);

        $this->assertSame([], $this->createDeleteButton()->getButtonData());
    }

    public function testActionButtonOpensPageWithoutConfirmation(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $button = new ActionButton($this->context, $this->authorization, 'Add', 'visus_sso/spkey/new', 'acl');

        $this->assertSame(
            "location.href = 'https\\u003A\\u002F\\u002Fadmin\\u002Fvisus_sso\\u002Fspkey\\u002Fnew';",
            $button->getButtonData()['on_click']
        );
    }

    public function testActionButtonPostsAfterConfirmation(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $button = new ActionButton(
            $this->context,
            $this->authorization,
            'Generate',
            'visus_sso/spkey/generate',
            'acl',
            'Generate it?'
        );

        $this->assertStringStartsWith(
            "deleteConfirm('Generate\\u0020it\\u003F', ",
            $button->getButtonData()['on_click']
        );
    }

    public function testActionButtonWithIdentityCheckAsksForIdentity(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $data = new ActionButton(
            $this->context,
            $this->authorization,
            'Generate',
            'visus_sso/spkey/generate',
            'acl',
            'Generate it?',
            isIdentityChecked: true
        )->getButtonData();

        $this->assertSame('', $data['on_click']);
        $this->assertSame(
            ['url' => 'https://admin/visus_sso/spkey/generate', 'title' => 'Generate', 'message' => 'Generate it?'],
            $data['data_attribute']['mage-init']['Visus_AdminSsoLogin/js/identity-check-button']
        );
    }

    public function testActionButtonIsMissingWithoutPermission(): void
    {
        $this->authorization->method('isAllowed')->willReturn(false);

        $button = new ActionButton($this->context, $this->authorization, 'Add', 'visus_sso/spkey/new', 'acl');

        $this->assertSame([], $button->getButtonData());
    }

    public function testModalButtonOpensModal(): void
    {
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->authorization->method('isAllowed')->with('acl')->willReturn(true);

        $data = new ModalButton($this->authorization, 'Import', 'form.form.modal', 'acl')->getButtonData();

        $this->assertSame(
            ['buttonAdapter' => ['actions' => [['targetName' => 'form.form.modal', 'actionName' => 'toggleModal']]]],
            $data['data_attribute']['mage-init']
        );
        $this->assertSame('secondary', $data['class']);
        $this->assertSame(30, $data['sort_order']);
    }

    public function testModalButtonIsMissingWithoutPermission(): void
    {
        $this->authorization->method('isAllowed')->willReturn(false);

        $button = new ModalButton($this->authorization, 'Import', 'form.form.modal', 'acl');

        $this->assertSame([], $button->getButtonData());
    }

    public function testTestButtonOpensPopupOfProvider(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->request->method('getParam')->with('provider_id')->willReturn('5');
        $this->authorization->method('isAllowed')->with('Visus_AdminSsoLogin::provider_test')->willReturn(true);

        $data = new TestButton($this->context, $this->authorization)->getButtonData();

        $this->assertSame(
            ['url' => 'https://admin/*/*/test/id/5', 'providerId' => 5],
            $data['data_attribute']['mage-init']['Visus_AdminSsoLogin/js/provider/test-button']
        );
    }

    /**
     * @param string|null $recordId
     * @param bool $isAllowed
     */
    #[DataProvider('missingDeleteButtonProvider')]
    public function testTestButtonIsMissing(?string $recordId, bool $isAllowed): void
    {
        $this->request->method('getParam')->willReturn($recordId);
        $this->authorization->method('isAllowed')->willReturn($isAllowed);

        $this->assertSame([], new TestButton($this->context, $this->authorization)->getButtonData());
    }

    /**
     * @return DeleteButton
     */
    private function createDeleteButton(): DeleteButton
    {
        return new DeleteButton(
            $this->context,
            $this->authorization,
            'provider_id',
            'Visus_AdminSsoLogin::provider_delete',
            'Delete it?'
        );
    }
}

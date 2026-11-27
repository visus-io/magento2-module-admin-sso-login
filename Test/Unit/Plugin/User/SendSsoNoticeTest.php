<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Plugin\User;

use Magento\Backend\App\ConfigInterface;
use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\User\Model\NotificatorException;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\Spi\NotificatorInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Plugin\User\SendSsoNotice;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

class SendSsoNoticeTest extends TestCase
{
    /**
     * @var TransportBuilder&Stub
     */
    private TransportBuilder&Stub $transportBuilder;

    /**
     * @var TransportInterface&Stub
     */
    private TransportInterface&Stub $transport;

    /**
     * @var UserResource&Stub
     */
    private UserResource&Stub $userResource;

    /**
     * @var ConfigInterface&Stub
     */
    private ConfigInterface&Stub $config;

    /**
     * @var StoreManagerInterface&Stub
     */
    private StoreManagerInterface&Stub $storeManager;

    #[\Override]
    protected function setUp(): void
    {
        $this->transport = $this->createStub(TransportInterface::class);
        $this->transportBuilder = $this->createStub(TransportBuilder::class);
        foreach (['setTemplateIdentifier', 'setTemplateModel', 'setTemplateOptions', 'setTemplateVars', 'setFrom',
            'addTo'] as $method) {
            $this->transportBuilder->method($method)->willReturnSelf();
        }

        $this->transportBuilder->method('getTransport')->willReturn($this->transport);
        $this->config = $this->createStub(ConfigInterface::class);
        $this->config->method('getValue')->willReturnMap([
            [SendSsoNotice::TEMPLATE_PATH, 'admin_visus_sso_forgot_email_template'],
            ['admin/emails/forgot_email_identity', 'general'],
        ]);
        $this->storeManager = $this->createStub(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturn($this->createStub(StoreInterface::class));
        $this->userResource = $this->createStub(UserResource::class);
    }

    public function testFailedSendThrowsNotificatorException(): void
    {
        $this->transport->method('sendMessage')->willThrowException(new RuntimeException('No mail server.'));

        $this->expectException(NotificatorException::class);
        $this->expectExceptionMessage('No mail server.');

        $this->createPlugin(true)->aroundSendForgotPassword(
            $this->createStub(NotificatorInterface::class),
            fn () => null,
            $this->createUser()
        );
    }

    /**
     * Create an admin user that has a new reset token from the forgot password page.
     */
    private function createUser(): User
    {
        // A real user without its resource model. Set the ID field that the resource model sets.
        $user = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
        $user->setData([
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'email' => 'ada@example.com',
            'rp_token' => 'token',
            'rp_token_created_at' => '2026-10-25 12:00:00',
        ]);
        $user->setIdFieldName('user_id')->setId(7);

        return $user;
    }

    /**
     * Create the plugin, with a check of SSO-managed users that finds a linked identity for every user or for none.
     *
     * @param bool $isManaged
     */
    private function createPlugin(bool $isManaged): SendSsoNotice
    {
        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willReturn($isManaged);

        $domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));

        return new SendSsoNotice(
            new ManagedUser($identityResource, $domainRepository),
            $this->transportBuilder,
            $this->config,
            $this->storeManager,
            $this->createStub(BackendHelper::class),
            $this->userResource
        );
    }
}

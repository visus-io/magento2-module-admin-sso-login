<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\ResourceModel\Provider;

use Magento\Framework\App\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditActor;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

class AuditActorTest extends TestCase
{
    private const string SET_VARIABLES = 'SET @visus_admin_sso_user_id = ?, @visus_admin_sso_email = ?,'
        . ' @visus_admin_sso_ip_address = ?';

    /**
     * @var AdapterInterface&MockObject
     */
    private MockObject $connection;

    /**
     * @var State&Stub
     */
    private Stub $appState;

    /**
     * @var AuthSessionDouble&Stub|AuthSessionDouble&MockObject
     */
    private AuthSessionDouble $authSession;

    /**
     * @var RemoteAddress&Stub
     */
    private Stub $remoteAddress;

    /**
     * @var AuditActor|null
     */
    private ?AuditActor $auditActor = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->appState = $this->createStub(State::class);
        $this->authSession = $this->createStub(AuthSessionDouble::class);
        $this->remoteAddress = $this->createStub(RemoteAddress::class);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return AuditActor
     */
    private function auditActor(): AuditActor
    {
        return $this->auditActor ??= new AuditActor($this->appState, $this->authSession, $this->remoteAddress);
    }

    public function testApplyNamesTheLoggedInAdmin(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn('7');
        $user->method('getEmail')->willReturn('alice@example.com');
        $this->appState->method('getAreaCode')->willReturn('adminhtml');
        $this->authSession->method('getUser')->willReturn($user);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.9');

        $this->connection->expects($this->once())
            ->method('query')
            ->with(self::SET_VARIABLES, [7, 'alice@example.com', '203.0.113.9']);

        $this->auditActor()->apply($this->connection);
    }

    public function testApplyNamesNobodyWhenNoAdminIsLoggedIn(): void
    {
        $this->appState->method('getAreaCode')->willReturn('adminhtml');
        $this->authSession->method('getUser')->willReturn(null);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.9');

        $this->connection->expects($this->once())
            ->method('query')
            ->with(self::SET_VARIABLES, [null, null, '203.0.113.9']);

        $this->auditActor()->apply($this->connection);
    }

    public function testApplyLeavesTheSessionAloneOutsideTheAdminArea(): void
    {
        $this->authSession = $this->createMock(AuthSessionDouble::class);
        $this->appState->method('getAreaCode')->willReturn('crontab');
        $this->authSession->expects($this->never())->method('getUser');
        $this->remoteAddress->method('getRemoteAddress')->willReturn(false);

        $this->connection->expects($this->once())
            ->method('query')
            ->with(self::SET_VARIABLES, [null, null, null]);

        $this->auditActor()->apply($this->connection);
    }

    public function testApplyWorksWhenNoAreaIsSet(): void
    {
        $this->authSession = $this->createMock(AuthSessionDouble::class);
        $this->appState->method('getAreaCode')->willThrowException(new LocalizedException(__('Area code is not set')));
        $this->authSession->expects($this->never())->method('getUser');

        $this->connection->expects($this->once())
            ->method('query')
            ->with(self::SET_VARIABLES, [null, null, null]);

        $this->auditActor()->apply($this->connection);
    }

    public function testClearUnsetsTheVariables(): void
    {
        $this->connection->expects($this->once())
            ->method('query')
            ->with(self::SET_VARIABLES, [null, null, null]);

        $this->auditActor()->clear($this->connection);
    }
}

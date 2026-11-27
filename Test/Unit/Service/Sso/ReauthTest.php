<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

/**
 * Unit tests of the re-authentication proof of the admin session.
 */
class ReauthTest extends TestCase
{
    /**
     * @var AuthSession&Stub
     */
    private AuthSession $authSession;

    /**
     * @var array<string,mixed> The admin session data
     */
    private array $data = [];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->data = [];

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(5);
        $this->authSession = $this->createStub(AuthSessionDouble::class);
        $this->authSession->method('getUser')->willReturn($user);
        $this->authSession->method('getData')->willReturnCallback(fn (string $key): mixed => $this->data[$key] ?? null);
        $this->authSession->method('setData')->willReturnCallback(function (string $key, mixed $value): AuthSession {
            $this->data[$key] = $value;

            return $this->authSession;
        });
        $this->authSession->method('unsetData')->willReturnCallback(function (string $key): AuthSession {
            unset($this->data[$key]);

            return $this->authSession;
        });
    }

    public function testProofHoldsOnceForItsUser(): void
    {
        $reauth = new Reauth($this->authSession);
        $reauth->markVerified();

        $this->assertTrue($reauth->isVerified(5));
        $this->assertTrue($reauth->consume(5));
        $this->assertFalse($reauth->consume(5));
    }

    public function testProofIsUsedUpByAnotherUser(): void
    {
        $reauth = new Reauth($this->authSession);
        $reauth->markVerified();

        $this->assertFalse($reauth->consume(6));
        $this->assertFalse($reauth->consume(5));
    }

    public function testExpiredProofDoesNotHold(): void
    {
        $this->data['visus_admin_sso_reauth'] = ['user_id' => 5, 'verified_at' => time() - Reauth::VALIDITY - 1];

        $this->assertFalse(new Reauth($this->authSession)->consume(5));
    }

    public function testNoProofDoesNotHold(): void
    {
        $this->assertFalse(new Reauth($this->authSession)->consume(5));
    }
}

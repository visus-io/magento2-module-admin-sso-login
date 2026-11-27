<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

/**
 * Unit tests of the SSO data of an admin session.
 */
class SsoSessionTest extends TestCase
{
    /**
     * @var AuthSession&Stub
     */
    private Stub $authSession;

    /**
     * @var array<string,mixed> The admin session data
     */
    private array $data = [];

    /**
     * @var int|null The ID of the logged in admin user
     */
    private ?int $userId = 7;

    #[\Override]
    protected function setUp(): void
    {
        $this->data = [];
        $this->userId = 7;
        $this->authSession = $this->createStub(AuthSessionDouble::class);
        $this->authSession->method('getUser')->willReturnCallback(function (): ?User {
            if ($this->userId === null) {
                return null;
            }

            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($this->userId);

            return $user;
        });
        $this->authSession->method('getData')->willReturnCallback(fn (string $key): mixed => $this->data[$key] ?? null);
        $this->authSession->method('setData')->willReturnCallback(function (string $key, mixed $value): AuthSession {
            $this->data[$key] = $value;

            return $this->authSession;
        });
    }

    public function testStartKeepsProviderUnderOneKey(): void
    {
        $ssoSession = new SsoSession($this->authSession);

        $ssoSession->start(4, true);

        $this->assertSame(4, $ssoSession->getProviderId());
        $this->assertSame(
            ['visus_admin_sso' => ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 7]],
            $this->data
        );
    }

    public function testDataOfAnotherAdminUserIsIgnored(): void
    {
        $this->authSession->method('isLoggedIn')->willReturn(true);
        $ssoSession = new SsoSession($this->authSession);
        $ssoSession->start(4, true);

        $this->userId = 8;

        $this->assertNull($ssoSession->getProviderId());
        $this->assertFalse($ssoSession->isSso());
        $this->assertFalse($ssoSession->isPhishingResistant());
    }

    /**
     * @param mixed $value The session data under the SSO key
     */
    #[DataProvider('invalidDataProvider')]
    public function testGetProviderIdIgnoresInvalidData(mixed $value): void
    {
        $this->data = ['visus_admin_sso' => $value];

        $this->assertNull(new SsoSession($this->authSession)->getProviderId());
    }

    /**
     * @return array<string,array{mixed}>
     */
    public static function invalidDataProvider(): array
    {
        return [
            'missing' => [null],
            'not an array' => [4],
            'no provider' => [[]],
            'not an int' => [['provider_id' => '4', 'user_id' => 7]],
            'started before the user was recorded' => [['provider_id' => 4]],
            'user ID not an int' => [['provider_id' => 4, 'user_id' => '7']],
        ];
    }

    /**
     * @param bool $isLoggedIn
     * @param int|null $providerId
     * @param bool $expected
     */
    #[DataProvider('sessionProvider')]
    public function testIsSso(bool $isLoggedIn, ?int $providerId, bool $expected): void
    {
        $this->authSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $ssoSession = new SsoSession($this->authSession);
        if ($providerId !== null) {
            $ssoSession->start($providerId, false);
        }

        $this->assertSame($expected, $ssoSession->isSso());
    }

    /**
     * @return array<string,array{bool,int|null,bool}>
     */
    public static function sessionProvider(): array
    {
        return [
            'sso session' => [true, 4, true],
            'password session' => [true, null, false],
            'logged out' => [false, 4, false],
        ];
    }

    /**
     * @param bool $isLoggedIn
     * @param mixed $value The session data under the SSO key
     * @param bool $expected
     */
    #[DataProvider('phishingResistantProvider')]
    public function testIsPhishingResistant(bool $isLoggedIn, mixed $value, bool $expected): void
    {
        $this->authSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $this->data = ['visus_admin_sso' => $value];

        $this->assertSame($expected, new SsoSession($this->authSession)->isPhishingResistant());
    }

    /**
     * @return array<string,array{bool,mixed,bool}>
     */
    public static function phishingResistantProvider(): array
    {
        return [
            'phishing-resistant' => [true, ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 7], true],
            'not phishing-resistant' => [
                true,
                ['provider_id' => 4, 'phishing_resistant' => false, 'user_id' => 7],
                false,
            ],
            'started before the flag' => [true, ['provider_id' => 4, 'user_id' => 7], false],
            'flag not a bool' => [true, ['provider_id' => 4, 'phishing_resistant' => 1, 'user_id' => 7], false],
            'no provider' => [true, ['phishing_resistant' => true, 'user_id' => 7], false],
            'another admin user' => [true, ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 8], false],
            'no admin user' => [true, ['provider_id' => 4, 'phishing_resistant' => true], false],
            'password session' => [true, null, false],
            'logged out' => [false, ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 7], false],
        ];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Plugin\TwoFactorAuth;

use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Plugin\TwoFactorAuth\GrantSsoSession;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

/**
 * Unit tests of the TwoFactorAuth GrantSsoSession plugin.
 */
class GrantSsoSessionTest extends TestCase
{
    /**
     * @param bool $result The result of isGranted()
     * @param bool $isLoggedIn
     * @param array<string,int|bool>|null $ssoData The SSO data of the session
     * @param bool $expected
     */
    #[DataProvider('sessionProvider')]
    public function testAfterIsGrantedGrantsOnlyPhishingResistantSsoSession(
        bool $result,
        bool $isLoggedIn,
        ?array $ssoData,
        bool $expected
    ): void {
        $authSession = $this->getMockBuilder(AuthSessionDouble::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isLoggedIn', 'getData', 'getUser'])
            ->getMock();
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(7);
        $authSession->method('getUser')->willReturn($user);
        $authSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $authSession->method('getData')->with('visus_admin_sso')->willReturn($ssoData);

        $this->assertSame(
            $expected,
            new GrantSsoSession(new SsoSession($authSession))->afterIsGranted(
                $this->createStub(TfaSessionInterface::class),
                $result
            )
        );
    }

    /**
     * @return array<string,array{bool,bool,array<string,int|bool>|null,bool}>
     */
    public static function sessionProvider(): array
    {
        return [
            'phishing-resistant sso session' => [
                false,
                true,
                ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 7],
                true,
            ],
            'other sso session' => [
                false,
                true,
                ['provider_id' => 4, 'phishing_resistant' => false, 'user_id' => 7],
                false,
            ],
            'sso session started before the flag' => [false, true, ['provider_id' => 4, 'user_id' => 7], false],
            'sso session of another admin user' => [
                false,
                true,
                ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 8],
                false,
            ],
            'password session' => [false, true, null, false],
            'logged out' => [false, false, ['provider_id' => 4, 'phishing_resistant' => true, 'user_id' => 7], false],
            'already granted' => [true, true, null, true],
        ];
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model;

use Magento\Backend\Model\Auth;
use Magento\Framework\Exception\AuthenticationException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the password login of admin users that single sign-on manages.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class PasswordLoginTest extends TestCase
{
    private const string PASSWORD = 'password123';
    private const string REFUSAL = 'This account signs in through single sign-on. Enter your email address to sign in.';
    private const string GENERIC_FAILURE = 'The account sign-in was incorrect or your account is disabled temporarily.';

    /**
     * @var Auth
     */
    private Auth $auth;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->auth = Bootstrap::getObjectManager()->create(Auth::class);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->auth->logout();
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'domain', 'email' => 'domain@example.com', 'password' => self::PASSWORD, 'role_id' => 1]
        ),
    ]
    public function testPasswordLoginRefusesDomainUser(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        $this->auth->login('domain', self::PASSWORD);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            UserFixture::class,
            [
                'username' => 'linked',
                'email' => 'linked@other.example.org',
                'password' => self::PASSWORD,
                'role_id' => 1,
            ],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testPasswordLoginRefusesLinkedUser(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        $this->auth->login('linked', self::PASSWORD);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'domain', 'email' => 'domain@example.com', 'password' => self::PASSWORD, 'role_id' => 1]
        ),
    ]
    public function testWrongPasswordOfDomainUserKeepsGenericFailure(): void
    {
        try {
            $this->auth->login('domain', 'wrongPassword1');
            $this->fail('The wrong password was accepted.');
        } catch (AuthenticationException $exception) {
            $this->assertStringStartsWith(self::GENERIC_FAILURE, $exception->getMessage());
        }

        $this->assertFalse($this->auth->isLoggedIn());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'local', 'email' => 'local@other.example.org', 'password' => self::PASSWORD, 'role_id' => 1]
        ),
    ]
    public function testPasswordLoginAcceptsOtherUser(): void
    {
        $this->auth->login('local', self::PASSWORD);

        $this->assertTrue($this->auth->isLoggedIn());
    }
}

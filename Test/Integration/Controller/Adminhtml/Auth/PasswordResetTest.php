<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Auth;

use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Validator\Exception as ValidatorException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Mail\Template\TransportBuilderMock;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Helper\Data as UserHelper;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the password reset of admin users that single sign-on manages.
 *
 * The password reset protection is off, so each test can request a reset.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class PasswordResetTest extends AbstractBackendController
{
    private const string NEW_PASSWORD = 'newPassword456';
    private const string REFUSAL
        = 'This admin user signs in through single sign-on. You cannot change the password of this user.';

    #[Config('admin/security/password_reset_protection_type', 0)]
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(UserFixture::class, ['email' => 'linked@sso.example.org', 'role_id' => 1], 'user'),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testForgotPasswordSendsSsoNoticeToLinkedUser(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');

        $this->requestReset('linked@sso.example.org');

        $this->assertStringStartsWith('Sign In With Single Sign-On', (string)$this->getSentMessage()->getSubject());
        $this->assertNull($this->reload($user)->getRpToken());
    }

    #[Config('admin/security/password_reset_protection_type', 0)]
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org']),
        DataFixture(UserFixture::class, ['email' => 'domain@example.org', 'role_id' => 1], 'user'),
    ]
    public function testForgotPasswordSendsSsoNoticeToDomainUser(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');

        $this->requestReset('domain@example.org');

        $this->assertStringStartsWith('Sign In With Single Sign-On', (string)$this->getSentMessage()->getSubject());
        $this->assertNull($this->reload($user)->getRpToken());
    }

    #[Config('admin/security/password_reset_protection_type', 0)]
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org']),
        DataFixture(UserFixture::class, ['email' => 'other@example.net', 'role_id' => 1], 'user'),
    ]
    public function testForgotPasswordSendsResetLinkToOtherUser(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');

        $this->requestReset('other@example.net');

        $this->assertStringStartsWith('Password Reset Confirmation', (string)$this->getSentMessage()->getSubject());
        $this->assertNotEmpty($this->reload($user)->getRpToken());
    }

    #[Config('admin/security/password_reset_protection_type', 0)]
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org']),
        DataFixture(UserFixture::class, ['email' => 'domain@example.org', 'role_id' => 1], 'user'),
    ]
    public function testResetPasswordPostRefusesDomainUser(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));
        $token = $this->_objectManager->get(UserHelper::class)->generateResetPasswordLinkToken();
        $user->changeResetPasswordLinkToken($token)->save();
        $hash = $this->reload($user)->getPassword();

        $this->getRequest()->setMethod(Http::METHOD_POST)
            ->setQueryValue('token', $token)
            ->setQueryValue('id', $user->getId())
            ->setPostValue(['password' => self::NEW_PASSWORD, 'confirmation' => self::NEW_PASSWORD]);
        $this->dispatch('backend/admin/auth/resetpasswordpost');

        $this->assertSessionMessages($this->equalTo([self::REFUSAL]), MessageInterface::TYPE_ERROR);
        $this->assertSame($hash, $this->reload($user)->getPassword());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(UserFixture::class, ['email' => 'linked@sso.example.org', 'role_id' => 1], 'user'),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testSavingNewPasswordOfLinkedUserIsRefused(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'))->setPassword(self::NEW_PASSWORD);

        $this->expectException(ValidatorException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        $user->save();
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org']),
        DataFixture(UserFixture::class, ['email' => 'domain@example.org', 'role_id' => 1], 'user'),
    ]
    public function testSavingNewPasswordAfterLeavingDomainIsRefused(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'))
            ->setEmail('domain@example.net')
            ->setPassword(self::NEW_PASSWORD);

        $this->expectException(ValidatorException::class);

        $user->save();
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org']),
        DataFixture(UserFixture::class, ['email' => 'domain@example.org', 'role_id' => 1], 'user'),
    ]
    public function testSavingDomainUserWithoutNewPasswordWorks(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'))->setFirstName('Grace');

        $user->save();

        $this->assertSame('Grace', $this->reload($user)->getFirstName());
    }

    /**
     * Post the forgot password form, and check that it answers as for any user.
     *
     * @param string $email
     */
    private function requestReset(string $email): void
    {
        $this->getRequest()->setPostValue('email', $email);
        $this->dispatch('backend/admin/auth/forgotpassword');

        $this->assertRedirect($this->equalTo($this->_objectManager->get(BackendHelper::class)->getHomePageUrl()));
        $this->assertSessionMessages(
            $this->equalTo(['We\'ll email you a link to reset your password.']),
            MessageInterface::TYPE_SUCCESS
        );
    }

    /**
     * Get the email that the last request sent.
     */
    private function getSentMessage(): EmailMessageInterface
    {
        $message = $this->_objectManager->get(TransportBuilderMock::class)->getSentMessage();
        $this->assertNotNull($message, 'No email was sent.');

        return $message;
    }

    /**
     * Load an admin user again from the database.
     *
     * @param User $user
     */
    private function reload(User $user): User
    {
        return $this->_objectManager->create(User::class)->load($user->getId());
    }
}

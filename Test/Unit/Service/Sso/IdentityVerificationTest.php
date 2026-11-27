<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;

/**
 * Unit tests of the IdentityVerification class and of the form meta that it decides.
 */
class IdentityVerificationTest extends TestCase
{
    /**
     * @var Auth&Stub|Auth&MockObject
     */
    private Auth $auth;

    /**
     * @var User&Stub|User&MockObject
     */
    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        $this->user = $this->withUserDefaults($this->createStub(User::class));
        $this->auth = $this->withAuthDefaults($this->createStub(Auth::class));
    }

    /**
     * Give the admin user, a stub or a mock, the ID of the tests.
     *
     * @param Stub $user
     * @return Stub
     */
    private function withUserDefaults(Stub $user): Stub
    {
        $user->method('getId')->willReturn(5);

        return $user;
    }

    /**
     * Let the auth model, a stub or a mock, return the admin user of the test.
     *
     * @param Stub $auth
     * @return Stub
     */
    private function withAuthDefaults(Stub $auth): Stub
    {
        // A test can replace the user with a mock, so look it up on each call.
        $auth->method('getUser')->willReturnCallback(fn (): User => $this->user);

        return $auth;
    }

    public function testVerifyChecksTheCurrentPasswordOfTheRequest(): void
    {
        $this->user = $this->withUserDefaults($this->createMock(User::class));
        $this->user->expects($this->once())->method('performIdentityCheck')->with('secret')->willReturnSelf();

        $this->createVerification(false)->verify($this->createRequest('secret'));
    }

    public function testVerifyRefusesWithoutAdminUser(): void
    {
        $auth = $this->createStub(Auth::class);
        $auth->method('getUser')->willReturn(null);

        $this->expectException(AuthenticationException::class);

        $this->createVerification(false, $auth)->verify($this->createRequest('secret'));
    }

    public function testVerifyLogsOutAUserThatTheChecksLockOut(): void
    {
        $this->auth = $this->withAuthDefaults($this->createMock(Auth::class));
        $this->user->method('performIdentityCheck')->willThrowException(new UserLockedException(__('Locked.')));
        $this->auth->expects($this->once())->method('logout');

        $this->expectException(UserLockedException::class);

        $this->createVerification(false)->verify($this->createRequest('wrong'));
    }

    public function testVerifyKeepsAWrongPasswordFailure(): void
    {
        $this->auth = $this->withAuthDefaults($this->createMock(Auth::class));
        $this->user->method('performIdentityCheck')->willThrowException(new AuthenticationException(__('Wrong.')));
        $this->auth->expects($this->never())->method('logout');

        $this->expectException(AuthenticationException::class);

        $this->createVerification(false)->verify($this->createRequest('wrong'));
    }

    public function testMetaKeepsThePasswordOfAUserWithAPassword(): void
    {
        $meta = ['general' => []];

        $this->assertSame($meta, new IdentityVerificationMeta($this->createVerification(false))->apply($meta));
    }

    public function testMetaReplacesThePasswordOfAManagedUserWithTheButton(): void
    {
        $meta = new IdentityVerificationMeta($this->createVerification(true))->apply([]);

        $children = $meta['identity_verification']['children'];
        $this->assertSame(
            ['visible' => false, 'validation' => ['required-entry' => false]],
            $children['current_password']['arguments']['data']['config']
        );
        $this->assertSame(
            ['visible' => true, 'url' => 'https://admin/visus_sso/reauth/start/'],
            $children['reauth_button']['arguments']['data']['config']
        );
    }

    /**
     * @param string $password
     */
    private function createRequest(string $password): RequestInterface
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with('current_password')->willReturn($password);

        return $request;
    }

    /**
     * @param bool $isManaged
     * @param Auth|null $auth
     */
    private function createVerification(bool $isManaged, ?Auth $auth = null): IdentityVerification
    {
        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willReturn($isManaged);

        $domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://admin/visus_sso/reauth/start/');

        return new IdentityVerification(
            $auth ?? $this->auth,
            new ManagedUser($identityResource, $domainRepository),
            $url
        );
    }
}

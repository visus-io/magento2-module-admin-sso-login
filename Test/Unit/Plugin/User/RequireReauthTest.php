<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Plugin\User;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Plugin\User\RequireReauth;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

class RequireReauthTest extends TestCase
{
    /**
     * @var bool
     */
    private bool $isProceeded = false;

    public function testCheckOfAnotherThanSessionUserKeepsPasswordCheck(): void
    {
        $reauth = $this->createMock(Reauth::class);
        $reauth->expects($this->never())->method('consume');

        $this->createPlugin(6, true, $reauth)->aroundPerformIdentityCheck($this->createUser(5), $this->proceed(), 'x');

        $this->assertTrue($this->isProceeded);
    }

    /**
     * @return callable
     */
    private function proceed(): callable
    {
        return function (): User {
            $this->isProceeded = true;

            return $this->createStub(User::class);
        };
    }

    /**
     * @param int $id
     */
    private function createUser(int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    /**
     * @param int $sessionUserId
     * @param bool $isManaged
     * @param Reauth $reauth
     */
    private function createPlugin(int $sessionUserId, bool $isManaged, Reauth $reauth): RequireReauth
    {
        $session = $this->createStub(AuthSessionDouble::class);
        $session->method('getUser')->willReturn($this->createUser($sessionUserId));

        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willReturn($isManaged);

        $domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));

        return new RequireReauth($session, new ManagedUser($identityResource, $domainRepository), $reauth);
    }
}

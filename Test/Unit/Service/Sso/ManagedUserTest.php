<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

class ManagedUserTest extends TestCase
{
    private const string SSO_EMAIL = 'ada@example.com';
    private const string OTHER_EMAIL = 'ada@example.org';

    /**
     * @var IdentityResource&Stub|IdentityResource&MockObject
     */
    private IdentityResource $identityResource;

    /**
     * @var DomainRepositoryInterface&Stub
     */
    private DomainRepositoryInterface&Stub $domainRepository;

    /**
     * @var ManagedUser|null
     */
    private ?ManagedUser $managedUser = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->identityResource = $this->createStub(IdentityResource::class);
        $this->domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $this->domainRepository->method('getByEmail')->willReturnCallback(
            fn (string $email): DomainInterface => $email === self::SSO_EMAIL
                ? $this->createStub(DomainInterface::class)
                : throw new NoSuchEntityException(__('No domain.'))
        );
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ManagedUser
     */
    private function managedUser(): ManagedUser
    {
        return $this->managedUser ??= new ManagedUser($this->identityResource, $this->domainRepository);
    }

    public function testLinkedUserIsManaged(): void
    {
        $this->identityResource = $this->createMock(IdentityResource::class);
        $this->identityResource->method('hasAdminUser')->with(7)->willReturn(true);

        $this->assertTrue($this->managedUser()->isManaged($this->createUser(7, self::OTHER_EMAIL)));
    }

    public function testUserOfDomainIsManaged(): void
    {
        $this->identityResource->method('hasAdminUser')->willReturn(false);

        $this->assertTrue($this->managedUser()->isManaged($this->createUser(7, self::SSO_EMAIL)));
    }

    public function testUserLeavingDomainIsManaged(): void
    {
        $this->identityResource->method('hasAdminUser')->willReturn(false);

        $this->assertTrue($this->managedUser()->isManaged($this->createUser(7, self::OTHER_EMAIL, self::SSO_EMAIL)));
    }

    public function testOtherUserIsNotManaged(): void
    {
        $this->identityResource->method('hasAdminUser')->willReturn(false);

        $this->assertFalse($this->managedUser()->isManaged($this->createUser(7, self::OTHER_EMAIL, self::OTHER_EMAIL)));
    }

    public function testNewUserIsNotLookedUpByIdentity(): void
    {
        $this->identityResource = $this->createMock(IdentityResource::class);
        $this->identityResource->expects($this->never())->method('hasAdminUser');

        $this->assertFalse($this->managedUser()->isManaged($this->createUser(null, self::OTHER_EMAIL)));
    }

    /**
     * Create an admin user with an email address, and the email address that the load gave it.
     *
     * @param int|null $id
     * @param string $email
     * @param string|null $origEmail
     */
    private function createUser(?int $id, string $email, ?string $origEmail = null): User
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getEmail', 'getOrigData'])
            ->getMock();
        $user->method('getId')->willReturn($id);
        $user->method('getEmail')->willReturn($email);
        $user->method('getOrigData')->with('email')->willReturn($origEmail);

        return $user;
    }
}

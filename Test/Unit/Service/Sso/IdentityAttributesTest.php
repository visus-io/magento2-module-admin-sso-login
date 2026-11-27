<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\IdentityAttributes;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

/**
 * Unit tests of the custom attributes of the current admin user.
 */
class IdentityAttributesTest extends TestCase
{
    /**
     * @var AuthSession&Stub
     */
    private Stub $authSession;

    /**
     * @var IdentityRepositoryInterface&MockObject
     */
    private MockObject $identityRepository;

    /**
     * @var int|null The provider ID of the admin session
     */
    private ?int $providerId = 2;

    /**
     * @var int|null The ID of the admin user
     */
    private ?int $userId = 7;

    #[\Override]
    protected function setUp(): void
    {
        $this->providerId = 2;
        $this->userId = 7;
        $this->authSession = $this->createStub(AuthSessionDouble::class);
        $this->authSession->method('isLoggedIn')->willReturnCallback(fn (): bool => $this->userId !== null);
        $this->authSession->method('getData')->willReturnCallback(
            fn (string $key): mixed => $key === 'visus_admin_sso' && $this->providerId !== null
                ? ['provider_id' => $this->providerId, 'phishing_resistant' => false, 'user_id' => $this->userId]
                : null
        );
        $this->authSession->method('getUser')->willReturnCallback(function (): ?User {
            if ($this->userId === null) {
                return null;
            }

            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($this->userId);

            return $user;
        });
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
    }

    public function testNotSsoReturnsNothing(): void
    {
        $this->providerId = null;
        $this->identityRepository->expects($this->never())->method('getByProviderAndAdminUser');

        $this->assertSame([], $this->createReader()->getAll());
    }

    public function testNoUserReturnsNothing(): void
    {
        $this->userId = null;
        $this->identityRepository->expects($this->never())->method('getByProviderAndAdminUser');

        $this->assertSame([], $this->createReader()->getAll());
    }

    public function testGetReadsAttributesOfIdentity(): void
    {
        $this->identityRepository->expects($this->once())
            ->method('getByProviderAndAdminUser')
            ->with(2, 7)
            ->willReturn($this->createIdentity(['department' => ['Sales', 'Ops']]));
        $reader = $this->createReader();

        $this->assertSame(['department' => ['Sales', 'Ops']], $reader->getAll());
        $this->assertSame(['Sales', 'Ops'], $reader->get('department'));
        $this->assertSame([], $reader->get('team'));
    }

    public function testMissingIdentityReturnsNothingAndIsReadOnce(): void
    {
        $this->identityRepository->expects($this->once())
            ->method('getByProviderAndAdminUser')
            ->willThrowException(new NoSuchEntityException());
        $reader = $this->createReader();

        $this->assertSame([], $reader->getAll());
        $this->assertSame([], $reader->get('department'));
    }

    public function testOtherUserIsReadAgain(): void
    {
        $this->identityRepository->expects($this->exactly(2))
            ->method('getByProviderAndAdminUser')
            ->willReturnCallback(
                fn (int $providerId, int $userId): IdentityInterface => $this->createIdentity(
                    ['team' => [$providerId . '-' . $userId]]
                )
            );
        $reader = $this->createReader();

        $this->assertSame(['2-7'], $reader->get('team'));

        $this->providerId = 3;
        $this->assertSame(['3-7'], $reader->get('team'));

        $this->providerId = 2;
        $this->assertSame(['2-7'], $reader->get('team'));
    }

    /**
     * @return IdentityAttributes
     */
    private function createReader(): IdentityAttributes
    {
        return new IdentityAttributes(
            new SsoSession($this->authSession),
            $this->authSession,
            $this->identityRepository
        );
    }

    /**
     * @param array<string,string[]> $attributes
     */
    private function createIdentity(array $attributes): IdentityInterface
    {
        $identity = $this->createStub(IdentityInterface::class);
        $identity->method('getAttributes')->willReturn($attributes);

        return $identity;
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Service\Sso\RequestPurposeResolver;

class RequestPurposeResolverTest extends TestCase
{
    /**
     * @param int|null $testAdminUserId
     * @param int|null $reauthAdminUserId
     * @param RequestPurpose $expected
     */
    #[DataProvider('purposeProvider')]
    public function testResolveTellsPurposeOfRequest(
        ?int $testAdminUserId,
        ?int $reauthAdminUserId,
        RequestPurpose $expected
    ): void {
        $request = $this->createStub(AuthnRequestInterface::class);
        $request->method('getTestAdminUserId')->willReturn($testAdminUserId);
        $request->method('getReauthAdminUserId')->willReturn($reauthAdminUserId);

        $this->assertSame($expected, (new RequestPurposeResolver())->resolve($request));
    }

    /**
     * @return array<string,array{int|null,int|null,RequestPurpose}>
     */
    public static function purposeProvider(): array
    {
        return [
            'login' => [null, null, RequestPurpose::Login],
            'test' => [3, null, RequestPurpose::Test],
            're-authentication' => [null, 3, RequestPurpose::Reauth],
        ];
    }
}

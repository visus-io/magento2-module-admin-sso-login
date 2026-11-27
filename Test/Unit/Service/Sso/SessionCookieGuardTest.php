<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Backend\Model\Session\AdminConfig;
use PHPUnit\Framework\TestCase;
use stdClass;
use Visus\AdminSsoLogin\Service\Sso\SessionCookieGuard;

class SessionCookieGuardTest extends TestCase
{
    public function testKeepBrowserSessionRemovesOnlyAdminSessionCookie(): void
    {
        $headers = $this->createHeaders([
            'Content-Type: text/html',
            'Set-Cookie: admin=new-session; path=/backend; secure; HttpOnly; SameSite=Lax',
            'Set-Cookie: visus_sso_request=deleted; Max-Age=0; path=/backend/visus_sso/saml/acs/',
            'set-cookie: administrator=other; path=/',
        ]);

        $this->createGuard($headers)->keepBrowserSession();

        $this->assertSame(
            [
                'Content-Type: text/html',
                'Set-Cookie: visus_sso_request=deleted; Max-Age=0; path=/backend/visus_sso/saml/acs/',
                'set-cookie: administrator=other; path=/',
            ],
            $headers->list
        );
    }

    public function testKeepBrowserSessionLeavesHeadersWithoutAdminSessionCookie(): void
    {
        $headers = $this->createHeaders(['Set-Cookie: visus_sso_request=deleted', 'X-Frame-Options: SAMEORIGIN']);
        $guard = $this->createGuard($headers, false);

        $guard->keepBrowserSession();

        $this->assertSame(
            ['Set-Cookie: visus_sso_request=deleted', 'X-Frame-Options: SAMEORIGIN'],
            $headers->list
        );
    }

    /**
     * Create a holder of a list of headers, which the guard changes.
     *
     * @param string[] $list
     */
    private function createHeaders(array $list): stdClass
    {
        $headers = new stdClass();
        $headers->list = $list;

        return $headers;
    }

    /**
     * Create a guard that works on a list of headers instead of the headers of PHP.
     *
     * @param stdClass $headers
     * @param bool $expectsChange
     */
    private function createGuard(stdClass $headers, bool $expectsChange = true): SessionCookieGuard
    {
        $adminConfig = $this->createStub(AdminConfig::class);
        $adminConfig->method('getName')->willReturn('admin');

        return new readonly class ($adminConfig, $headers, $expectsChange, $this) extends SessionCookieGuard {
            /**
             * @param AdminConfig $adminConfig
             * @param stdClass $headers The holder of the list of headers
             * @param bool $expectsChange
             * @param TestCase $test
             */
            public function __construct(
                AdminConfig $adminConfig,
                private stdClass $headers,
                private bool $expectsChange,
                private TestCase $test
            ) {
                parent::__construct($adminConfig);
            }

            protected function getHeaders(): array
            {
                return $this->headers->list;
            }

            protected function removeHeaders(string $name): void
            {
                $this->test->assertTrue($this->expectsChange, 'The guard changes headers without a session cookie.');
                $this->headers->list = array_values(array_filter(
                    $this->headers->list,
                    static fn (string $header): bool => stripos($header, $name . ':') !== 0
                ));
            }

            protected function addHeader(string $header): void
            {
                $this->headers->list[] = $header;
            }
        };
    }
}

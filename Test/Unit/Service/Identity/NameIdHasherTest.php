<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Identity;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\Identity\NameIdHasher;

class NameIdHasherTest extends TestCase
{
    public function testHashIsSha256OfNameId(): void
    {
        $this->assertSame(hash('sha256', 'user@example.com'), (new NameIdHasher())->hash('user@example.com'));
    }

    public function testNameIdsDifferingOnlyByCaseHashDifferently(): void
    {
        $hasher = new NameIdHasher();

        $this->assertNotSame($hasher->hash('user@example.com'), $hasher->hash('User@example.com'));
    }
}

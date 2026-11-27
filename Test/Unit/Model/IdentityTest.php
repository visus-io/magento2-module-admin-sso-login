<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Visus\AdminSsoLogin\Model\Identity;

class IdentityTest extends TestCase
{
    public function testSetNameIdLeavesHashToResource(): void
    {
        $identity = $this->createIdentity()->setNameId('user@example.com');

        $this->assertSame('user@example.com', $identity->getNameId());
        $this->assertNull($identity->getNameIdHash());
    }

    public function testAttributesDefaultToEmptyList(): void
    {
        $identity = $this->createIdentity();
        $this->assertSame([], $identity->getAttributes());

        $identity->setAttributes(['department' => ['Sales']]);
        $this->assertSame(['department' => ['Sales']], $identity->getAttributes());
    }

    /**
     * Build the model without its framework dependencies.
     *
     * The tests use only the data accessors.
     */
    private function createIdentity(): Identity
    {
        return (new ReflectionClass(Identity::class))->newInstanceWithoutConstructor();
    }
}

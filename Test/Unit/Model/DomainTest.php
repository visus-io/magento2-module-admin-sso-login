<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Visus\AdminSsoLogin\Model\Domain;

class DomainTest extends TestCase
{
    public function testSetDomainStoresValueAsGiven(): void
    {
        $domain = $this->createDomain()->setDomain('@Example.COM');

        $this->assertSame('@Example.COM', $domain->getDomain());
    }

    public function testIdGettersCastToInt(): void
    {
        $domain = $this->createDomain();
        $domain->setData('domain_id', '4');
        $domain->setData('provider_id', '3');

        $this->assertSame(4, $domain->getDomainId());
        $this->assertSame(3, $domain->getProviderId());
    }

    public function testIdGettersReturnNullWhenUnset(): void
    {
        $domain = $this->createDomain();

        $this->assertNull($domain->getDomainId());
        $this->assertNull($domain->getProviderId());
    }

    /**
     * Build the model without its framework dependencies.
     *
     * The tests use only the data accessors.
     */
    private function createDomain(): Domain
    {
        return (new ReflectionClass(Domain::class))->newInstanceWithoutConstructor();
    }
}

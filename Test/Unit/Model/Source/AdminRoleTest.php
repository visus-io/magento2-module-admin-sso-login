<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use Magento\Authorization\Model\ResourceModel\Role\Collection as RoleCollection;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Authorization\Model\Role;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Source\AdminRole;

class AdminRoleTest extends TestCase
{
    public function testToOptionArrayListsRoleGroupsOnce(): void
    {
        $role = $this->createMock(Role::class);
        $role->method('getId')->willReturn('3');
        $role->method('getData')->with('role_name')->willReturn('Administrators');

        $collection = $this->createMock(RoleCollection::class);
        $collection->expects($this->once())->method('addFieldToFilter')->with('role_type', 'G')->willReturnSelf();
        $collection->expects($this->once())->method('setOrder')->with('role_name', 'ASC')->willReturnSelf();
        $collection->method('getItems')->willReturn([$role]);

        $factory = $this->createMock(RoleCollectionFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($collection);

        $source = new AdminRole($factory);

        $expected = [['value' => 3, 'label' => 'Administrators']];
        $this->assertSame($expected, $source->toOptionArray());
        $this->assertSame($expected, $source->toOptionArray());
    }
}

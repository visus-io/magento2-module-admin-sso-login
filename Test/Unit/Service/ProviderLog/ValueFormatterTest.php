<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ProviderLog;

use Magento\Authorization\Model\ResourceModel\Role\Collection as RoleCollection;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Authorization\Model\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\ProviderLog\ValueFormatter;

class ValueFormatterTest extends TestCase
{
    /**
     * @var RoleCollectionFactory&Stub|RoleCollectionFactory&MockObject
     */
    private RoleCollectionFactory $roleCollectionFactory;

    /**
     * @var ValueFormatter|null
     */
    private ?ValueFormatter $formatter = null;

    /**
     * @var CertificateFormatter&MockObject
     */
    private MockObject $certificateFormatter;

    #[\Override]
    protected function setUp(): void
    {
        $this->roleCollectionFactory = $this->createStub(RoleCollectionFactory::class);

        $this->certificateFormatter = $this->createMock(CertificateFormatter::class);
        $this->certificateFormatter->method('format')->with('PEM')->willReturn('SHA-256 AB:CD (CN=idp.example.com)');
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ValueFormatter
     */
    private function formatter(): ValueFormatter
    {
        return $this->formatter ??= new ValueFormatter($this->roleCollectionFactory, $this->certificateFormatter);
    }

    public function testFormatKeepsNull(): void
    {
        $this->roleCollectionFactory = $this->createMock(RoleCollectionFactory::class);
        $this->roleCollectionFactory->expects($this->never())->method('create');

        $this->assertNull($this->formatter()->format('idp_x509_cert', null));
        $this->assertNull($this->formatter()->format('default_role_id', null));
    }

    /**
     * @return array<string,array{string,string,string}>
     */
    public static function formatProvider(): array
    {
        return [
            'other field' => ['idp_sso_url', 'https://idp.example.com/sso', 'https://idp.example.com/sso'],
            'certificate' => ['idp_x509_cert', 'PEM', 'SHA-256 AB:CD (CN=idp.example.com)'],
            'role ID' => ['default_role_id', '3', 'Administrators (ID 3)'],
            'ID of role that is gone' => ['default_role_id', '9', 'ID 9'],
            'auto-provision on' => ['auto_provision', '1', 'Yes'],
            'auto-provision off' => ['auto_provision', '0', 'No'],
            'active' => ['is_active', '1', 'Yes'],
            'inactive' => ['is_active', '0', 'No'],
        ];
    }

    /**
     * @param string $field
     * @param string $value
     * @param string $expected
     */
    #[DataProvider('formatProvider')]
    public function testFormat(string $field, string $value, string $expected): void
    {
        $this->roleCollectionFactory->method('create')
            ->willReturn($this->createRoleCollection([3 => 'Administrators']));

        $this->assertSame($expected, $this->formatter()->format($field, $value));
    }

    public function testFormatLoadsRolesOnce(): void
    {
        $this->roleCollectionFactory = $this->createMock(RoleCollectionFactory::class);
        $this->roleCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn($this->createRoleCollection([3 => 'Administrators']));

        $this->formatter()->format('default_role_id', '3');
        $this->formatter()->format('default_role_id', '9');
    }

    /**
     * Create a role collection with the given roles.
     *
     * @param array<int,string> $roles The role names, with the role ID as the key
     * @return RoleCollection&Stub
     */
    private function createRoleCollection(array $roles): Stub
    {
        $items = [];
        foreach ($roles as $roleId => $name) {
            $role = $this->createMock(Role::class);
            $role->method('getId')->willReturn((string)$roleId);
            $role->method('getData')->with('role_name')->willReturn($name);
            $items[] = $role;
        }

        $collection = $this->createMock(RoleCollection::class);
        $collection->method('addFieldToFilter')->with('role_type', 'G')->willReturnSelf();
        $collection->method('getItems')->willReturn($items);

        return $collection;
    }
}

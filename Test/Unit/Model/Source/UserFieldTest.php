<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Source\UserField;
use Visus\AdminSsoLogin\Service\Provider\Settings;

class UserFieldTest extends TestCase
{
    public function testToOptionArrayListsAdditionalUserFields(): void
    {
        $source = new UserField(new Settings(['interface_locale' => 'Interface Locale', 'email' => 'Email']));

        $this->assertSame(
            [['value' => 'interface_locale', 'label' => 'Interface Locale']],
            $source->toOptionArray()
        );
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Source\AttributePreset;
use Visus\AdminSsoLogin\Service\Provider\AttributePresets;

class AttributePresetTest extends TestCase
{
    public function testToOptionArrayCarriesMappingAndGroupAttribute(): void
    {
        $options = new AttributePreset(new AttributePresets())->toOptionArray();

        $this->assertSame('entra', $options[0]['value']);
        $this->assertSame('Microsoft Entra ID', (string)$options[0]['label']);
        $this->assertSame(
            'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname',
            $options[0]['mapping']['firstname']
        );
        $this->assertSame('http://schemas.microsoft.com/ws/2008/06/identity/claims/groups', $options[0]['groups']);
        $this->assertStringContainsString('object IDs', $options[0]['note']);
    }
}

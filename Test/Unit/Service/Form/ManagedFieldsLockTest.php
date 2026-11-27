<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Form;

use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Escaper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Visus\AdminSsoLogin\Service\Form\ManagedFieldsLock;

class ManagedFieldsLockTest extends TestCase
{
    public function testLocksManagedFieldsDropsPasswordsAndAddsNotice(): void
    {
        $elements = [];
        foreach (['firstname', 'email', 'interface_locale'] as $name) {
            $element = (new ReflectionClass(Text::class))->newInstanceWithoutConstructor();
            $element->setData(['name' => $name, 'required' => true]);
            $elements[$name] = $element;
        }

        $fieldset = $this->getMockBuilder(Fieldset::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getElements', 'removeField', 'addField'])
            ->getMock();
        $fieldset->method('getElements')->willReturn(array_values($elements));
        $removed = [];
        $fieldset->method('removeField')->willReturnCallback(function (string $id) use (&$removed, $fieldset) {
            $removed[] = $id;

            return $fieldset;
        });
        $fieldset->expects($this->once())->method('addField')
            ->with(ManagedFieldsLock::NOTICE_FIELD, 'note', $this->callback(
                fn (array $config): bool => str_contains($config['text'], 'message-notice')
                    && str_contains($config['text'], 'Change them &amp; there.')
            ), '^');

        new ManagedFieldsLock(new Escaper())->lock($fieldset, ['email'], __('Change them & there.'));

        $this->assertSame(['password', 'confirmation'], $removed);
        $this->assertTrue($elements['email']->getData('disabled'));
        $this->assertFalse($elements['email']->getData('required'));
        $this->assertSame('Your identity provider manages this field.', (string)$elements['email']->getData('note'));
        $this->assertNull($elements['firstname']->getData('disabled'));
        $this->assertNull($elements['interface_locale']->getData('disabled'));
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ProviderLog;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Service\ProviderLog\SettingsDiff;

class SettingsDiffTest extends TestCase
{
    /**
     * @var SettingsDiff
     */
    private SettingsDiff $diff;

    #[\Override]
    protected function setUp(): void
    {
        $this->diff = new SettingsDiff();
    }

    public function testUpdateKeepsOnlyTheChangedKeys(): void
    {
        $old = '{"attribute_mapping":{"email":"email","firstname":null},"sign_authn_request":false,"rules":[]}';
        $new = '{"attribute_mapping":{"email":"mail","firstname":null},"sign_authn_request":false,'
            . '"rules":[{"attribute":"groups"}],"amr_attribute":"amr"}';

        $this->assertSame(
            [
                'old' => "attribute_mapping.email: \"email\"\nrules: []\nrules.0.attribute: (not set)\n"
                    . 'amr_attribute: (not set)',
                'new' => "attribute_mapping.email: \"mail\"\nrules: (not set)\nrules.0.attribute: \"groups\"\n"
                    . 'amr_attribute: "amr"',
            ],
            $this->diff->diff($old, $new)
        );
    }

    public function testKeepsNullFalseAndEmptyStringApart(): void
    {
        $this->assertSame(
            ['old' => "a: null\nb: false", 'new' => "a: \"\"\nb: 0"],
            $this->diff->diff('{"a":null,"b":false}', '{"a":"","b":0}')
        );
    }

    public function testCreateListsEveryKeyOfTheNewSettings(): void
    {
        $this->assertSame(
            ['old' => null, 'new' => "signature_algorithm: \"http://www.w3.org/2001/04/xmldsig-more#rsa-sha256\""],
            $this->diff->diff(null, '{"signature_algorithm":"http:\/\/www.w3.org\/2001\/04\/xmldsig-more#rsa-sha256"}')
        );
    }

    public function testDeleteListsEveryKeyOfTheOldSettings(): void
    {
        $this->assertSame(
            ['old' => "attribute_mapping.email: \"email\"\nsync_on_login: true", 'new' => null],
            $this->diff->diff('{"attribute_mapping":{"email":"email"},"sync_on_login":true}', null)
        );
    }

    /**
     * @return array<string,array{string|null,string|null}>
     */
    public static function unchangedProvider(): array
    {
        return [
            'no settings' => [null, null],
            'same settings in another order' => ['{"a":1,"b":{"c":2}}', '{"b":{"c":2},"a":1}'],
            'invalid JSON' => ['{"a":', '{"a":1}'],
            'scalar JSON' => ['"text"', '{"a":1}'],
        ];
    }

    #[DataProvider('unchangedProvider')]
    public function testReturnsNullWhenThereIsNothingToReduce(?string $old, ?string $new): void
    {
        $this->assertNull($this->diff->diff($old, $new));
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Provider;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Metadata\KeyDescriptor;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Provider\SpMetadataBuilder;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

class SpMetadataBuilderTest extends TestCase
{
    private const string CERTIFICATE = "-----BEGIN CERTIFICATE-----\nQUJD\nREVG\n-----END CERTIFICATE-----\n";

    public function testBuildDescribesServiceProviderOfProvider(): void
    {
        $entity = $this->createBuilder([])->build($this->createProvider(
            ['want_assertions_signed' => true],
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'
        ));

        $this->assertSame('https://admin.test/visus_sso/saml/metadata/code/okta', $entity->entityId);
        $this->assertCount(1, $entity->spSsoDescriptors);

        $sp = $entity->spSsoDescriptors[0];
        $this->assertSame([XmlNamespace::Protocol->value], $sp->protocolSupportEnumeration);
        $this->assertFalse($sp->authnRequestsSigned);
        $this->assertTrue($sp->wantAssertionsSigned);
        $this->assertSame(['urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'], $sp->nameIdFormats);
        $this->assertCount(1, $sp->assertionConsumerServices);

        $acs = $sp->assertionConsumerServices[0];
        $this->assertSame(Binding::HttpPost->value, $acs->binding);
        $this->assertSame('https://admin.test/visus_sso/saml/acs/code/okta', $acs->location);
        $this->assertSame(0, $acs->index);
        $this->assertTrue($acs->isDefault);
        $this->assertSame([], $sp->keyDescriptors);
    }

    public function testBuildLeavesOutEmptyNameIdFormat(): void
    {
        $entity = $this->createBuilder([])->build($this->createProvider([], null));

        $this->assertSame([], $entity->spSsoDescriptors[0]->nameIdFormats);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unsupportedNameIdFormatProvider(): array
    {
        return [
            'transient' => ['urn:oasis:names:tc:SAML:2.0:nameid-format:transient'],
            'entity' => ['urn:oasis:names:tc:SAML:2.0:nameid-format:entity'],
        ];
    }

    #[DataProvider('unsupportedNameIdFormatProvider')]
    public function testBuildLeavesOutUnsupportedNameIdFormat(string $nameIdFormat): void
    {
        $entity = $this->createBuilder([])->build($this->createProvider([], $nameIdFormat));

        $this->assertSame([], $entity->spSsoDescriptors[0]->nameIdFormats);
    }

    /**
     * @param array<string,bool> $settings
     * @param string[] $expectedUses
     */
    #[DataProvider('keyUseProvider')]
    public function testBuildListsEachKeyForEachUse(array $settings, array $expectedUses): void
    {
        $other = "-----BEGIN CERTIFICATE-----\nR0hJ\n-----END CERTIFICATE-----\n";
        $entity = $this->createBuilder([self::CERTIFICATE, $other])->build($this->createProvider($settings));

        $sp = $entity->spSsoDescriptors[0];
        $this->assertSame(
            $expectedUses,
            array_map(
                static fn (KeyDescriptor $key): string => $key->use?->value . ':' . $key->keyInfo->x509Certificates[0],
                $sp->keyDescriptors
            )
        );
        $this->assertSame($settings['sign_authn_request'], $sp->authnRequestsSigned);
    }

    /**
     * @return array<string,array{array<string,bool>,string[]}>
     */
    public static function keyUseProvider(): array
    {
        return [
            'signing' => [
                ['sign_authn_request' => true, 'want_assertions_encrypted' => false],
                ['signing:QUJDREVG', 'signing:R0hJ'],
            ],
            'encryption' => [
                ['sign_authn_request' => false, 'want_assertions_encrypted' => true],
                ['encryption:QUJDREVG', 'encryption:R0hJ'],
            ],
            'both' => [
                ['sign_authn_request' => true, 'want_assertions_encrypted' => true],
                ['signing:QUJDREVG', 'signing:R0hJ', 'encryption:QUJDREVG', 'encryption:R0hJ'],
            ],
        ];
    }

    public function testBuildIsRefusedWithoutKeyWhenProviderSigns(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('There is no active service provider key that has not expired');

        $this->createBuilder([])->build($this->createProvider(['sign_authn_request' => true]));
    }

    /**
     * @param array<string,mixed> $settings
     * @param string|null $nameIdFormat
     */
    private function createProvider(array $settings, ?string $nameIdFormat = null): ProviderInterface
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getCode')->willReturn('okta');
        $provider->method('getSettings')->willReturn($settings);
        $provider->method('getNameIdFormat')->willReturn($nameIdFormat);

        return $provider;
    }

    /**
     * @param string[] $certificates The certificates of the usable keys
     */
    private function createBuilder(array $certificates): SpMetadataBuilder
    {
        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string
                => 'https://admin.test/' . $route . '/code/' . $params['code']
        );

        $keys = array_map(function (string $certificate): ServiceProviderKeyInterface {
            $key = $this->createStub(ServiceProviderKeyInterface::class);
            $key->method('getX509Cert')->willReturn($certificate);

            return $key;
        }, $certificates);
        $keyRepository = $this->createStub(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getSigningList')->willReturn($keys);

        return new SpMetadataBuilder(
            new Endpoints($backendUrl),
            $keyRepository,
            new Settings(),
            new CertificateFormatter()
        );
    }
}

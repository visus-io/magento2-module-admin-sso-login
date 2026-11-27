<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterfaceFactory;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\Generator;

class GeneratorTest extends TestCase
{
    public function testGenerateCreatesMatchingRsaKeyAndCertificateForAdminHost(): void
    {
        $values = [];
        $key = $this->createMock(ServiceProviderKeyInterface::class);
        $key->method('setX509Cert')->willReturnCallback(function (string $pem) use (&$values, $key) {
            $values['cert'] = $pem;

            return $key;
        });
        $key->method('setPrivateKey')->willReturnCallback(function (string $pem) use (&$values, $key) {
            $values['key'] = $pem;

            return $key;
        });
        $key->expects($this->once())->method('setIsActive')->with(true)->willReturnSelf();

        $factory = $this->createStub(ServiceProviderKeyInterfaceFactory::class);
        $factory->method('create')->willReturn($key);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://admin.example.com/');

        $this->assertSame($key, new Generator($factory, $url)->generate());

        $details = openssl_x509_parse($values['cert']);
        $this->assertSame('admin.example.com', $details['subject']['CN']);
        $this->assertSame($details['subject'], $details['issuer']);

        // OpenSSL counts days of 86400 seconds. strtotime() uses the local time, which changes at a DST change.
        $this->assertEqualsWithDelta(
            time() + Generator::VALIDITY_DAYS * 86400,
            $details['validTo_time_t'],
            60
        );
        $this->assertSame('RSA-SHA256', $details['signatureTypeSN']);

        $privateKey = openssl_pkey_get_private($values['key']);
        $this->assertSame(Generator::KEY_BITS, openssl_pkey_get_details($privateKey)['bits']);
        $this->assertTrue(openssl_x509_check_private_key($values['cert'], $privateKey));
    }
}

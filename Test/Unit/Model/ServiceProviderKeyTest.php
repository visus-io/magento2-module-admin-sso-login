<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as ServiceProviderKeyResource;
use Visus\AdminSsoLogin\Model\ServiceProviderKey;

class ServiceProviderKeyTest extends TestCase
{
    /**
     * @var EncryptorInterface&Stub|EncryptorInterface&MockObject
     */
    private EncryptorInterface $encryptor;

    /**
     * @var ServiceProviderKey|null
     */
    private ?ServiceProviderKey $serviceProviderKey = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->encryptor = $this->createStub(EncryptorInterface::class);
    }

    /**
     * Create the subject on first use. A test can replace a stub with a mock before that.
     *
     * @return ServiceProviderKey
     */
    private function serviceProviderKey(): ServiceProviderKey
    {
        return $this->serviceProviderKey ??= new ServiceProviderKey(
            $this->createStub(Context::class),
            $this->createStub(Registry::class),
            $this->encryptor,
            $this->createStub(ServiceProviderKeyResource::class)
        );
    }

    public function testSetPrivateKeyStoresOnlyTheEncryptedValue(): void
    {
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->encryptor->expects($this->once())->method('encrypt')->with('pem')->willReturn('0:3:cipher');

        $this->serviceProviderKey()->setPrivateKey('pem');

        $this->assertSame('0:3:cipher', $this->serviceProviderKey()->getData(ServiceProviderKeyInterface::PRIVATE_KEY));
    }

    public function testGetPrivateKeyDecryptsTheStoredValue(): void
    {
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->serviceProviderKey()->setData(ServiceProviderKeyInterface::PRIVATE_KEY, '0:3:cipher');
        $this->encryptor->expects($this->once())->method('decrypt')->with('0:3:cipher')->willReturn('pem');

        $this->assertSame('pem', $this->serviceProviderKey()->getPrivateKey());
    }

    public function testGetPrivateKeyReturnsNullWhenNoKeyIsSet(): void
    {
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->encryptor->expects($this->never())->method('decrypt');

        $this->assertNull($this->serviceProviderKey()->getPrivateKey());
    }

    public function testSetX509CertSetsTheExpiryOfTheCertificate(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = openssl_csr_new(['commonName' => 'sp.example.com'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256']), $certificate);

        $this->serviceProviderKey()->setX509Cert($certificate);

        $expected = gmdate('Y-m-d H:i:s', openssl_x509_parse($certificate)['validTo_time_t']);
        $this->assertSame($expected, $this->serviceProviderKey()->getExpiresAt());
    }

    public function testSetX509CertClearsTheExpiryOfAnUnreadableCertificate(): void
    {
        $this->serviceProviderKey()->setData(ServiceProviderKeyInterface::EXPIRES_AT, '2030-01-01 00:00:00');

        $this->serviceProviderKey()->setX509Cert('not a certificate');

        $this->assertNull($this->serviceProviderKey()->getExpiresAt());
    }
}

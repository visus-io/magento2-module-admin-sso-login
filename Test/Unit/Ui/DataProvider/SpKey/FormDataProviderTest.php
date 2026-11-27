<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Ui\DataProvider\SpKey;

use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\Collection;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\CollectionFactory;
use Visus\AdminSsoLogin\Model\ServiceProviderKey;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;
use Visus\AdminSsoLogin\Ui\DataProvider\SpKey\FormDataProvider;

class FormDataProviderTest extends TestCase
{
    /**
     * @var Collection&Stub
     */
    private Stub $collection;

    /**
     * @var RequestInterface&Stub
     */
    private Stub $request;

    #[\Override]
    protected function setUp(): void
    {
        $this->collection = $this->createStub(Collection::class);
        $this->request = $this->createStub(RequestInterface::class);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function expiryProvider(): array
    {
        return [
            'in the admin timezone' => ['2029-10-16 12:00:00', 'local 2029-10-16 12:00:00'],
            'expired key is marked' => ['2020-01-01 00:00:00', 'local 2020-01-01 00:00:00 (expired)'],
        ];
    }

    /**
     * @param string $expiresAt
     * @param string $label
     */
    #[DataProvider('expiryProvider')]
    public function testKeyGetsItsExpiryLabel(string $expiresAt, string $label): void
    {
        $this->collection->method('getItems')->willReturn([$this->createKey($expiresAt)]);

        $data = $this->createDataProvider()->getData();

        $this->assertSame($label, $data[3]['expires_at_label']);
    }

    public function testNewKeyHidesTheExpiryAndTheSummary(): void
    {
        $this->request->method('getParam')->willReturn(null);

        $meta = $this->createDataProvider()->getMeta();

        $fields = $meta['general']['children'];
        $this->assertFalse($fields['expires_at']['arguments']['data']['config']['visible']);
        $this->assertFalse($fields['certificate_summary']['arguments']['data']['config']['visible']);
    }

    public function testSavedKeyShowsTheExpiry(): void
    {
        $this->request->method('getParam')->willReturn('3');

        $meta = $this->createDataProvider()->getMeta();

        $this->assertArrayNotHasKey('expires_at', $meta['general']['children']);
    }

    /**
     * Create a saved key that expires at a UTC time.
     *
     * @param string $expiresAt
     * @return ServiceProviderKey&Stub
     */
    private function createKey(string $expiresAt): Stub
    {
        $key = $this->createStub(ServiceProviderKey::class);
        $key->method('getKeyId')->willReturn(3);
        $key->method('getX509Cert')->willReturn('not a certificate');
        $key->method('isActive')->willReturn(true);
        $key->method('getExpiresAt')->willReturn($expiresAt);

        return $key;
    }

    /**
     * Create the data provider.
     */
    private function createDataProvider(): FormDataProvider
    {
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($this->collection);

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(static fn (string $date): string => 'local ' . $date);

        return new FormDataProvider(
            'visus_admin_sso_sp_key_form_data_source',
            'key_id',
            'key_id',
            $collectionFactory,
            $this->createStub(DataPersistorInterface::class),
            $this->request,
            new CertificateFormatter(),
            $timezone,
            new IdentityVerificationMeta(new IdentityVerification(
                $this->createStub(Auth::class),
                new ManagedUser(
                    $this->createStub(IdentityResource::class),
                    $this->createStub(DomainRepositoryInterface::class)
                ),
                $this->createStub(UrlInterface::class)
            ))
        );
    }
}

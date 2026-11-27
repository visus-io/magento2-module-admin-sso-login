<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Domain;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class SaveTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::domain_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/domain/save';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[DataFixture(Provider::class, as: 'provider')]
    public function testSaveCreatesNormalizedDomain(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post(['domain' => ' @Example.COM. ', 'provider_id' => $provider->getProviderId()]);

        $this->assertRedirect($this->stringContains('visus_sso/domain/index'));

        $domain = $this->getSavedDomain('example.com');
        $this->assertSame($provider->getProviderId(), $domain->getProviderId());
    }

    /**
     * A new domain receives a verification key, and stays unverified whatever the form posts.
     */
    #[DataFixture(Provider::class, as: 'provider')]
    public function testSaveCreatesUnverifiedDomainWithVerificationKey(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post([
            'domain' => 'example.com',
            'provider_id' => $provider->getProviderId(),
            'is_verified' => '1',
            'verified_at' => '2020-01-01 00:00:00',
            'verification_key' => 'posted',
        ]);

        $domain = $this->getSavedDomain('example.com');
        $this->assertFalse($domain->isVerified());
        $this->assertNull($domain->getVerifiedAt());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$domain->getVerificationKey());
        $this->assertSame(
            'visus-admin-sso-verification=' . $domain->getVerificationKey(),
            $domain->getVerificationRecord()
        );
    }

    /**
     * A verification belongs to the domain name, so a new name makes the domain unverified.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testRenameMakesDomainUnverified(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $key = $domain->getVerificationKey();

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => 'renamed.example.net',
            'provider_id' => $fixtures->get('provider')->getProviderId(),
        ]);

        $saved = $this->getSavedDomain('renamed.example.net');
        $this->assertFalse($saved->isVerified());
        $this->assertNull($saved->getVerifiedAt());
        $this->assertSame($key, $saved->getVerificationKey());
    }

    /**
     * A save that keeps the name keeps the verification and the key, whatever the form posts.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
        DataFixture(Provider::class, as: 'other'),
    ]
    public function testProviderChangeKeepsVerification(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => 'example.net',
            'provider_id' => $fixtures->get('other')->getProviderId(),
            'is_verified' => '0',
            'verification_key' => '',
        ]);

        $saved = $this->getSavedDomain('example.net');
        $this->assertTrue($saved->isVerified());
        $this->assertSame($domain->getVerifiedAt(), $saved->getVerifiedAt());
        $this->assertSame($domain->getVerificationKey(), $saved->getVerificationKey());
    }

    /**
     * A key that cannot be decrypted, such as one encrypted with another key, gives way to a new key on save.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testSaveReplacesKeyThatCannotBeDecrypted(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $connection->update(
            $connection->getTableName('visus_admin_sso_domain'),
            ['verification_key' => '0:3:not-a-valid-ciphertext'],
            ['domain_id = ?' => $domain->getDomainId()]
        );

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => 'example.net',
            'provider_id' => $fixtures->get('provider')->getProviderId(),
        ]);

        $saved = $this->getSavedDomain('example.net');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$saved->getVerificationKey());
        $this->assertNotSame($domain->getVerificationKey(), $saved->getVerificationKey());
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testInvalidDomainIsReported(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post(['domain' => 'localhost', 'provider_id' => $provider->getProviderId()]);

        $this->assertRedirect($this->stringContains('visus_sso/domain/new'));
        $this->assertSessionMessages(
            $this->equalTo(
                ['&quot;localhost&quot; is not a valid email domain. Use a domain such as &quot;example.com&quot;.']
            ),
            MessageInterface::TYPE_ERROR
        );
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testDuplicateDomainIsReported(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post(['domain' => 'example.net', 'provider_id' => $provider->getProviderId()]);

        $this->assertSessionMessages(
            $this->equalTo(['The &quot;example.net&quot; domain already has an SSO provider.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
        DataFixture(Provider::class, as: 'other'),
    ]
    public function testSaveMovesDomainToOtherProvider(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $other = $fixtures->get('other');

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => 'example.net',
            'provider_id' => $other->getProviderId(),
        ]);

        $saved = $this->_objectManager->create(DomainRepositoryInterface::class)
            ->getById((int)$domain->getDomainId());
        $this->assertSame($other->getProviderId(), $saved->getProviderId());
    }

    /**
     * The domain of the email address of the admin user makes them an SSO user, who may not move it.
     */
    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'domain'),
        DataFixture(Provider::class, as: 'other'),
    ]
    public function testSaveRefusesTheDomainOfTheAdmin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $this->loginAsManagedAdmin();

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => self::SSO_DOMAIN,
            'provider_id' => $fixtures->get('other')->getProviderId(),
        ]);

        $this->assertRedirect($this->stringContains('domain_id/' . $domain->getDomainId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;sso.example.org&quot; domain because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $saved = $this->_objectManager->create(DomainRepositoryInterface::class)
            ->getById((int)$domain->getDomainId());
        $this->assertSame($fixtures->get('provider')->getProviderId(), $saved->getProviderId());
    }

    /**
     * Another domain of the provider of the admin does not make them an SSO user, so they may change it.
     */
    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN]),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testSaveChangesAnotherDomainOfTheProviderOfTheAdmin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $this->loginAsManagedAdmin();

        $this->post([
            'domain_id' => $domain->getDomainId(),
            'domain' => 'example.org',
            'provider_id' => $fixtures->get('provider')->getProviderId(),
        ]);

        $this->assertRedirect($this->stringContains('visus_sso/domain/index'));
        $this->assertSame(
            'example.org',
            $this->_objectManager->create(DomainRepositoryInterface::class)
                ->getById((int)$domain->getDomainId())
                ->getDomain()
        );
    }

    /**
     * Post the form to the controller.
     *
     * @param array<string,mixed> $data
     */
    private function post(array $data): void
    {
        $data += ['current_password' => Bootstrap::ADMIN_PASSWORD];
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue($data);

        $this->dispatch($this->uri);
    }

    /**
     * Get a saved domain by name, verified or not.
     *
     * @param string $name
     */
    private function getSavedDomain(string $name): DomainInterface
    {
        $domainId = $this->_objectManager->get(DomainResource::class)->getIdByDomain($name);
        $this->assertNotNull($domainId, sprintf('The %s domain is not saved.', $name));

        return $this->_objectManager->create(DomainRepositoryInterface::class)->getById($domainId);
    }
}

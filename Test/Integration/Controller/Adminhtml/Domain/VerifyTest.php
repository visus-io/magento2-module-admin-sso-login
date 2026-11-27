<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Domain;

use Magento\Framework\App\Request\Http;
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
use Visus\AdminSsoLogin\Service\Domain\OwnershipVerifier;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;
use Visus\AdminSsoLogin\Test\Integration\Double\TxtLookup;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class VerifyTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::domain_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/domain/verify';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->_objectManager->removeSharedInstance(OwnershipVerifier::class);
        parent::tearDown();
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            Domain::class,
            ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net', 'is_verified' => false],
            'domain'
        ),
    ]
    public function testVerifyWithRecordVerifiesDomain(): void
    {
        $domain = $this->getDomain();
        $this->useRecords(['example.net' => [(string)$domain->getVerificationRecord()]]);

        $this->postVerify($domain, Bootstrap::ADMIN_PASSWORD);

        $this->assertRedirect($this->stringContains('visus_sso/domain/edit/domain_id/' . $domain->getDomainId()));
        $this->assertSessionMessages(
            $this->equalTo(['The TXT record proves the ownership of the &quot;example.net&quot; domain.']),
            MessageInterface::TYPE_SUCCESS
        );
        $this->assertTrue($this->reload($domain)->isVerified());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testVerifyWithoutRecordRemovesVerification(): void
    {
        $domain = $this->getDomain();
        $this->useRecords([]);

        $this->postVerify($domain, Bootstrap::ADMIN_PASSWORD);

        $this->assertSessionMessages(
            $this->equalTo([
                'No TXT record of the &quot;example.net&quot; domain has the verification value. Add the record, wait'
                . ' until the DNS change spreads, then try again.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertFalse($this->reload($domain)->isVerified());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testVerifyWithFailedDnsQueryKeepsStatus(): void
    {
        $domain = $this->getDomain();
        $this->useRecords([], true);

        $this->postVerify($domain, Bootstrap::ADMIN_PASSWORD);

        $this->assertSessionMessages(
            $this->equalTo([
                'The DNS lookup of the &quot;example.net&quot; domain could not be completed. Its verification status'
                . ' did not change. Try again later.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertTrue($this->reload($domain)->isVerified());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            Domain::class,
            ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net', 'is_verified' => false],
            'domain'
        ),
    ]
    public function testVerifyWithoutPasswordChecksNothing(): void
    {
        $domain = $this->getDomain();
        $lookup = $this->useRecords(['example.net' => [(string)$domain->getVerificationRecord()]]);

        $this->postVerify($domain, null);

        $this->assertSame([], $lookup->queries);
        $this->assertFalse($this->reload($domain)->isVerified());
    }

    /**
     * The domain of the email address of the admin user makes them an SSO user, who may not check it.
     */
    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'domain'),
    ]
    public function testVerifyRefusesTheDomainOfTheAdmin(): void
    {
        $domain = $this->getDomain();
        $lookup = $this->useRecords([]);
        $this->loginAsManagedAdmin();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('domain_id', $domain->getDomainId());
        $this->dispatch($this->uri);

        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;sso.example.org&quot; domain because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSame([], $lookup->queries);
        $this->assertTrue($this->reload($domain)->isVerified());
    }

    /**
     * Make the verifier answer from fixed TXT records.
     *
     * @param array<string,string[]> $records
     * @param bool $fails True if each query fails, such as a DNS time-out
     */
    private function useRecords(array $records, bool $fails = false): TxtLookup
    {
        $lookup = new TxtLookup($records, $fails);
        $this->_objectManager->addSharedInstance(
            $this->_objectManager->create(OwnershipVerifier::class, ['txtLookup' => $lookup]),
            OwnershipVerifier::class
        );

        return $lookup;
    }

    /**
     * Post the verification of the domain.
     *
     * @param DomainInterface $domain
     * @param string|null $password
     */
    private function postVerify(DomainInterface $domain, ?string $password): void
    {
        $params = ['domain_id' => $domain->getDomainId()];
        if ($password !== null) {
            $params['current_password'] = $password;
        }

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams($params);
        $this->dispatch($this->uri);
    }

    /**
     * Get the domain of the fixture.
     */
    private function getDomain(): DomainInterface
    {
        return DataFixtureStorageManager::getStorage()->get('domain');
    }

    /**
     * Load the domain again from the database.
     *
     * @param DomainInterface $domain
     */
    private function reload(DomainInterface $domain): DomainInterface
    {
        return $this->_objectManager->create(DomainRepositoryInterface::class)->getById((int)$domain->getDomainId());
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Service\Domain;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Cron\VerifyDomains;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Service\Domain\OwnershipVerifier;
use Visus\AdminSsoLogin\Service\Domain\VerificationResult;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Double\TxtLookup;

/**
 * Integration tests of the TXT record check of the domain ownership, and of its effect on SSO.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class OwnershipVerifierTest extends TestCase
{
    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'is_verified' => false], 'domain'),
    ]
    public function testMatchingRecordVerifiesDomain(): void
    {
        $domain = $this->getFixtureDomain();
        $lookup = new TxtLookup([
            (string)$domain->getDomain() => ['v=spf1 -all', ' ' . $domain->getVerificationRecord() . ' '],
        ]);

        $this->assertSame(VerificationResult::Verified, $this->createVerifier($lookup)->verify($domain));

        $saved = $this->reload($domain);
        $this->assertTrue($saved->isVerified());
        $this->assertNotNull($saved->getVerifiedAt());
        $this->assertSame([(string)$domain->getDomain()], $lookup->queries);
    }

    /**
     * @return array<string,array{callable(DomainInterface): string[]}>
     */
    public static function nonMatchingRecordsProvider(): array
    {
        return [
            'no record' => [static fn (DomainInterface $domain): array => []],
            'other records only' => [static fn (DomainInterface $domain): array => ['v=spf1 -all']],
            'other value' => [
                static fn (DomainInterface $domain): array => [
                    DomainInterface::TXT_RECORD_KEY . '=' . str_repeat('0', 64),
                ],
            ],
            'value without the key' => [
                static fn (DomainInterface $domain): array => [(string)$domain->getVerificationKey()],
            ],
            'other key name' => [
                static fn (DomainInterface $domain): array => [
                    'google-site-verification=' . $domain->getVerificationKey(),
                ],
            ],
        ];
    }

    /**
     * @param callable(DomainInterface): string[] $records
     */
    #[
        DataProvider('nonMatchingRecordsProvider'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testMissingRecordRemovesVerification(callable $records): void
    {
        $domain = $this->getFixtureDomain();
        $this->assertTrue($domain->isVerified());
        $lookup = new TxtLookup([(string)$domain->getDomain() => $records($domain)]);

        $this->assertSame(VerificationResult::NotProven, $this->createVerifier($lookup)->verify($domain));

        $saved = $this->reload($domain);
        $this->assertFalse($saved->isVerified());
        $this->assertNull($saved->getVerifiedAt());
    }

    /**
     * A DNS query without a definitive answer, such as a time-out, keeps the verification status as it was.
     *
     * @param bool $verifiedBefore
     */
    #[
        DataProvider('booleanProvider'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testFailedDnsQueryKeepsVerificationStatus(bool $verifiedBefore): void
    {
        $domain = $this->getFixtureDomain();
        if (!$verifiedBefore) {
            $this->objectManager->get(DomainResource::class)->markUnverified((int)$domain->getDomainId());
        }

        $before = $this->reload($domain);
        $lookup = new TxtLookup([(string)$domain->getDomain() => [(string)$domain->getVerificationRecord()]], true);

        $this->assertSame(VerificationResult::Inconclusive, $this->createVerifier($lookup)->verify($before));

        $saved = $this->reload($domain);
        $this->assertSame($verifiedBefore, $saved->isVerified());
        $this->assertSame($before->getVerifiedAt(), $saved->getVerifiedAt());
    }

    /**
     * @return array<string,array{string|null}>
     */
    public static function unusableKeyProvider(): array
    {
        return [
            'no key' => [null],
            'empty key' => [''],
            'key that cannot be decrypted' => ['0:3:not-a-valid-ciphertext'],
        ];
    }

    /**
     * A domain without a usable key fails at once, without a DNS query.
     *
     * @param string|null $storedKey
     */
    #[
        DataProvider('unusableKeyProvider'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testUnusableKeyRemovesVerificationWithoutDnsQuery(?string $storedKey): void
    {
        $domain = $this->getFixtureDomain();
        $record = (string)$domain->getVerificationRecord();
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $connection->update(
            $connection->getTableName('visus_admin_sso_domain'),
            [DomainInterface::VERIFICATION_KEY => $storedKey],
            [DomainInterface::DOMAIN_ID . ' = ?' => $domain->getDomainId()]
        );
        $domain = $this->reload($domain);
        $lookup = new TxtLookup([(string)$domain->getDomain() => [$record]]);

        $this->assertSame(VerificationResult::NotProven, $this->createVerifier($lookup)->verify($domain));

        $this->assertSame([], $lookup->queries);
        $this->assertFalse($this->reload($domain)->isVerified());
    }

    /**
     * A check that confirms the verification keeps the time when the domain became verified.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testConfirmedVerificationKeepsVerificationTime(): void
    {
        $domain = $this->getFixtureDomain();
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $connection->update(
            $connection->getTableName('visus_admin_sso_domain'),
            [DomainInterface::VERIFIED_AT => '2020-01-01 00:00:00'],
            [DomainInterface::DOMAIN_ID . ' = ?' => $domain->getDomainId()]
        );
        $lookup = new TxtLookup([(string)$domain->getDomain() => [(string)$domain->getVerificationRecord()]]);

        $this->assertSame(
            VerificationResult::Verified,
            $this->createVerifier($lookup)->verify($this->reload($domain))
        );

        $this->assertSame('2020-01-01 00:00:00', $this->reload($domain)->getVerifiedAt());
    }

    /**
     * A check of a domain loaded before a rename does not verify the new name, even when the old name has the record.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            Domain::class,
            ['provider_id' => '$provider.provider_id$', 'domain' => 'owned.example.org', 'is_verified' => false],
            'domain'
        ),
    ]
    public function testStaleCheckDoesNotVerifyRenamedDomain(): void
    {
        $stale = $this->reload($this->getFixtureDomain());
        $repository = $this->objectManager->create(DomainRepositoryInterface::class);
        $repository->save($this->reload($stale)->setDomain('victim.example.org'));
        $lookup = new TxtLookup(['owned.example.org' => [(string)$stale->getVerificationRecord()]]);

        $this->createVerifier($lookup)->verify($stale);

        $saved = $this->reload($stale);
        $this->assertSame('victim.example.org', $saved->getDomain());
        $this->assertFalse($saved->isVerified());
    }

    /**
     * A save of a domain loaded before an ownership check keeps the result of the check.
     *
     * @param bool $verifiedBefore
     */
    #[
        DataProvider('booleanProvider'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Provider::class, as: 'other'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testSaveOfStaleDomainKeepsCheckResult(bool $verifiedBefore): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $this->getFixtureDomain();
        $resource = $this->objectManager->get(DomainResource::class);
        if (!$verifiedBefore) {
            $resource->markUnverified((int)$domain->getDomainId());
        }

        $stale = $this->reload($domain);
        if ($verifiedBefore) {
            $resource->markUnverified((int)$domain->getDomainId());
        } else {
            $resource->markVerified(
                (int)$domain->getDomainId(),
                (string)$domain->getDomain(),
                (string)$domain->getVerificationKey()
            );
        }

        $this->objectManager->create(DomainRepositoryInterface::class)
            ->save($stale->setProviderId((int)$fixtures->get('other')->getProviderId()));

        $saved = $this->reload($domain);
        $this->assertSame((int)$fixtures->get('other')->getProviderId(), $saved->getProviderId());
        $this->assertSame(!$verifiedBefore, $saved->isVerified());
        $this->assertSame($domain->getVerificationKey(), $saved->getVerificationKey());
    }

    /**
     * @return array<string,array{bool}>
     */
    public static function booleanProvider(): array
    {
        return ['verified before the check' => [true], 'unverified before the check' => [false]];
    }

    /**
     * The cron job checks each domain. The unexpected failure of one domain does not stop the others.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'broken'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'is_verified' => false], 'new'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'gone'),
    ]
    public function testCronChecksEachDomain(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $broken = $fixtures->get('broken');
        $new = $fixtures->get('new');
        $gone = $fixtures->get('gone');
        $lookup = new TxtLookup(
            [(string)$new->getDomain() => [(string)$new->getVerificationRecord()]],
            false,
            [(string)$broken->getDomain()]
        );

        $this->objectManager->create(VerifyDomains::class, ['verifier' => $this->createVerifier($lookup)])
            ->execute();

        $this->assertContains((string)$broken->getDomain(), $lookup->queries);
        $this->assertTrue($this->reload($broken)->isVerified());
        $this->assertTrue($this->reload($new)->isVerified());
        $this->assertFalse($this->reload($gone)->isVerified());
    }

    /**
     * SSO does not use a domain whose ownership is not verified.
     */
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            Domain::class,
            ['provider_id' => '$provider.provider_id$', 'domain' => 'example.org', 'is_verified' => false],
            'domain'
        ),
    ]
    public function testRepositoryIgnoresUnverifiedDomain(): void
    {
        $repository = $this->objectManager->create(DomainRepositoryInterface::class);
        $this->assertFalse($this->objectManager->get(ManagedUser::class)->isManaged($this->createUser()));

        try {
            $repository->getByEmail('ada@example.org');
            $this->fail('The repository returned an unverified domain.');
        } catch (NoSuchEntityException $exception) {
            $this->assertSame('The "example.org" domain is not verified.', $exception->getMessage());
        }

        $domain = $this->getFixtureDomain();
        $lookup = new TxtLookup([(string)$domain->getDomain() => [(string)$domain->getVerificationRecord()]]);
        $this->createVerifier($lookup)->verify($domain);

        $this->assertSame($domain->getDomainId(), $repository->getByEmail('ada@example.org')->getDomainId());
        $this->assertTrue($this->objectManager->get(ManagedUser::class)->isManaged($this->createUser()));
    }

    /**
     * Create an unsaved admin user with an email address of the example.org domain.
     */
    private function createUser(): User
    {
        return $this->objectManager->get(UserFactory::class)->create()->setEmail('ada@example.org');
    }

    /**
     * Create the verifier with a TXT lookup that does not query the DNS.
     *
     * @param TxtLookup $lookup
     */
    private function createVerifier(TxtLookup $lookup): OwnershipVerifier
    {
        return $this->objectManager->create(OwnershipVerifier::class, ['txtLookup' => $lookup]);
    }

    /**
     * Get the domain of the fixture.
     */
    private function getFixtureDomain(): DomainInterface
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
        return $this->objectManager->create(DomainRepositoryInterface::class)->getById((int)$domain->getDomainId());
    }
}

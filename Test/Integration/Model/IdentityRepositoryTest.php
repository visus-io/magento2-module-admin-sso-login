<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[
    DataFixture(Provider::class, as: 'provider'),
    DataFixture(UserFixture::class, as: 'user'),
    DataFixture(
        Identity::class,
        [
            'provider_id' => '$provider.provider_id$',
            'admin_user_id' => '$user.id$',
            'email' => '$user.email$',
            'attributes' => self::ATTRIBUTES,
        ],
        'identity'
    ),
]
class IdentityRepositoryTest extends TestCase
{
    private const array ATTRIBUTES = ['department' => ['Sales']];

    /**
     * @var IdentityRepositoryInterface
     */
    private IdentityRepositoryInterface $repository;

    #[\Override]
    protected function setUp(): void
    {
        $this->repository = Bootstrap::getObjectManager()->get(IdentityRepositoryInterface::class);
    }

    public function testListUnserializesTheAttributes(): void
    {
        $identity = DataFixtureStorageManager::getStorage()->get('identity');

        $this->assertSame(self::ATTRIBUTES, $this->getListed($identity)->getAttributes());
    }

    public function testSavingAListedIdentityKeepsTheAttributes(): void
    {
        $identity = DataFixtureStorageManager::getStorage()->get('identity');

        $listed = $this->getListed($identity);
        $listed->setLastLoginAt('2026-10-18 12:00:00');
        $this->repository->save($listed);

        $saved = $this->repository->getById((int)$identity->getIdentityId());
        $this->assertSame(self::ATTRIBUTES, $saved->getAttributes());
    }

    /**
     * Get an identity through the list of the repository.
     *
     * @param IdentityInterface $identity
     */
    private function getListed(IdentityInterface $identity): IdentityInterface
    {
        $criteria = Bootstrap::getObjectManager()->create(SearchCriteriaBuilder::class)
            ->addFilter(IdentityInterface::IDENTITY_ID, $identity->getIdentityId())
            ->create();
        $items = $this->repository->getList($criteria)->getItems();
        $this->assertCount(1, $items);

        return reset($items);
    }
}

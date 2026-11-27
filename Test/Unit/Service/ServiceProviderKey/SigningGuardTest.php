<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProviderKey;

use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderSearchResultsInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\SigningGuard;

class SigningGuardTest extends TestCase
{
    public function testRemovingLastSigningKeysIsRefusedWhileProvidersSign(): void
    {
        $guard = $this->createGuard([1, 2], ['Okta' => true, 'Entra' => false, 'Google' => '1']);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(
            'These identity providers sign authentication requests: Okta, Google. Keep an active service provider key'
            . ' that has not expired'
        );

        $guard->assertCanRemove([1, 2, 3]);
    }

    /**
     * @param int[] $signingKeyIds
     * @param array<string,mixed> $providers Provider names and their sign_authn_request setting
     * @param int[] $removedKeyIds
     */
    #[DataProvider('allowedRemovalProvider')]
    public function testRemovalIsAllowed(array $signingKeyIds, array $providers, array $removedKeyIds): void
    {
        // The guard mock fails if the guard reads the active keys. The call must not throw an exception.
        $this->createGuard($signingKeyIds, $providers)->assertCanRemove($removedKeyIds);
    }

    /**
     * @return array<string,array{int[],array<string,mixed>,int[]}>
     */
    public static function allowedRemovalProvider(): array
    {
        return [
            'another key can still sign' => [[1, 2], ['Okta' => true], [1]],
            'only keys that cannot sign are removed' => [[1], ['Okta' => true], [5]],
            'no key can sign already' => [[], ['Okta' => true], [5]],
            'no provider signs' => [[1], ['Okta' => false, 'Entra' => null], [1]],
        ];
    }

    /**
     * Create the guard with the keys that can sign and the providers.
     *
     * The guard must not read the active keys, because an expired active key cannot sign.
     *
     * @param int[] $signingKeyIds
     * @param array<string,mixed> $providers Provider names and their sign_authn_request setting
     */
    private function createGuard(array $signingKeyIds, array $providers): SigningGuard
    {
        $keys = [];
        foreach ($signingKeyIds as $keyId) {
            $key = $this->createStub(ServiceProviderKeyInterface::class);
            $key->method('getKeyId')->willReturn($keyId);
            $keys[] = $key;
        }

        $keyRepository = $this->createMock(ServiceProviderKeyRepositoryInterface::class);
        $keyRepository->method('getSigningList')->willReturn($keys);
        $keyRepository->expects($this->never())->method('getActiveList');

        $items = [];
        foreach ($providers as $name => $signs) {
            $provider = $this->createStub(ProviderInterface::class);
            $provider->method('getName')->willReturn($name);
            $provider->method('getSettings')->willReturn(
                $signs === null ? [] : [Settings::SIGN_AUTHN_REQUEST => $signs]
            );
            $items[] = $provider;
        }

        $results = $this->createStub(ProviderSearchResultsInterface::class);
        $results->method('getItems')->willReturn($items);

        $providerRepository = $this->createStub(ProviderRepositoryInterface::class);
        $providerRepository->method('getList')->willReturn($results);

        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteria::class));

        return new SigningGuard($keyRepository, $providerRepository, $searchCriteriaBuilder, new Settings());
    }
}

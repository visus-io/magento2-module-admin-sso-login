<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * Keeps a service provider key that can sign active while a provider signs its authentication requests.
 *
 * Only an active key whose certificate has not expired can sign. An expired key does not count. Thus the admin can
 * remove an expired key, but an expired key does not let the admin remove the last key that can sign.
 */
readonly class SigningGuard
{
    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param ProviderRepositoryInterface $providerRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param Settings $settings
     */
    public function __construct(
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private ProviderRepositoryInterface $providerRepository,
        private SearchCriteriaBuilder $searchCriteriaBuilder,
        private Settings $settings
    ) {
    }

    /**
     * Check that the admin can delete or deactivate the keys.
     *
     * While a provider signs requests, the guard refuses a change that leaves no key that can sign. The guard accepts
     * a change that does not affect the last keys that can sign, also when no key can sign before the change.
     *
     * @param int[] $keyIds The keys to delete or deactivate
     * @throws LocalizedException When the change leaves the signing providers without a key
     */
    public function assertCanRemove(array $keyIds): void
    {
        $signingKeys = $this->keyRepository->getSigningList();
        if (!$signingKeys || array_any(
            $signingKeys,
            fn (ServiceProviderKeyInterface $key): bool => !in_array((int)$key->getKeyId(), $keyIds, true)
        )) {
            return;
        }

        $names = $this->getSigningProviderNames();
        if ($names) {
            throw new LocalizedException(__(
                'These identity providers sign authentication requests: %1. Keep an active service provider key '
                . 'that has not expired, or turn off "Sign Authentication Requests" for them first.',
                implode(', ', $names)
            ));
        }
    }

    /**
     * Get the names of the providers that sign their authentication requests.
     *
     * @return string[]
     */
    private function getSigningProviderNames(): array
    {
        $names = [];
        foreach ($this->providerRepository->getList($this->searchCriteriaBuilder->create())->getItems() as $provider) {
            if ($this->settings->normalize($provider->getSettings())[Settings::SIGN_AUTHN_REQUEST]) {
                $names[] = $provider->getName();
            }
        }

        return $names;
    }
}

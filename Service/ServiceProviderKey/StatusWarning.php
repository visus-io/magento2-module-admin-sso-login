<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Framework\Phrase;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Tells the admin when the service provider keys can no longer sign or decrypt.
 */
readonly class StatusWarning
{
    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     */
    public function __construct(
        private ServiceProviderKeyRepositoryInterface $keyRepository
    ) {
    }

    /**
     * Get the warning about the keys, if there is one.
     *
     * @return Phrase|null Null when an active key has not expired
     */
    public function get(): ?Phrase
    {
        if (!$this->keyRepository->getActiveList()) {
            return __('No service provider key is active. The providers cannot sign requests or decrypt assertions.');
        }

        if (!$this->keyRepository->getSigningList()) {
            return __(
                'Every active service provider key has expired. The providers cannot sign requests. Generate a new'
                . ' key, and give its certificate to the identity providers.'
            );
        }

        return null;
    }
}

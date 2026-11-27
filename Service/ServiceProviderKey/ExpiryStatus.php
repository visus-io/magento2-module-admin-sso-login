<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Framework\Phrase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;

/**
 * The service provider key whose certificate expires last, when it expires within the warning period.
 */
readonly class ExpiryStatus
{
    /**
     * @param ServiceProviderKeyInterface $key
     * @param int $daysLeft The days until the certificate expires, rounded up. 0 or less after the expiry.
     * @param string $expiresAt The expiry time, formatted for the admin
     */
    public function __construct(
        public ServiceProviderKeyInterface $key,
        public int $daysLeft,
        public string $expiresAt
    ) {
    }

    /**
     * Tell if the certificate has expired.
     */
    public function isExpired(): bool
    {
        return $this->daysLeft <= 0;
    }

    /**
     * Get the short description of the status.
     */
    public function getTitle(): Phrase
    {
        if ($this->isExpired()) {
            return __('The SSO service provider certificate has expired');
        }

        return $this->daysLeft === 1
            ? __('The SSO service provider certificate expires in 1 day')
            : __('The SSO service provider certificate expires in %1 days', $this->daysLeft);
    }

    /**
     * Get the description of the status and what to do.
     */
    public function getDescription(): Phrase
    {
        if ($this->isExpired()) {
            return __(
                'The certificate of service provider key #%1 expired on %2, and no other active key replaces it.'
                . ' The identity providers can refuse the signed requests. Generate a new key, and give its'
                . ' certificate to the identity providers.',
                $this->key->getKeyId(),
                $this->expiresAt
            );
        }

        return __(
            'The certificate of service provider key #%1 expires on %2, and no other active key replaces it.'
            . ' Generate a new key, and give its certificate to the identity providers before then.',
            $this->key->getKeyId(),
            $this->expiresAt
        );
    }
}

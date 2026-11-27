<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Domain;

use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Exception\TxtLookupException;
use Visus\AdminSsoLogin\Api\TxtLookupInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;

/**
 * Checks the TXT record that proves the ownership of a domain, and saves the result.
 *
 * A domain without a verification key, or with a key that cannot be decrypted, is not verified, without a DNS query.
 * Otherwise a TXT record of the domain must have the value DomainInterface::TXT_RECORD_KEY, "=", then the
 * verification key. A DNS answer without that record removes the verification. A DNS query without a definitive
 * answer, such as a time-out, changes nothing: a temporary resolver failure must not turn off SSO for the domain.
 */
readonly class OwnershipVerifier
{
    /**
     * @param TxtLookupInterface $txtLookup
     * @param DomainResource $domainResource
     * @param LoggerInterface $logger
     */
    public function __construct(
        private TxtLookupInterface $txtLookup,
        private DomainResource $domainResource,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Check the domain, and save the result.
     *
     * @param DomainInterface $domain
     * @return VerificationResult Verified only if the TXT record proves the ownership of the domain as the caller
     *     loaded it
     * @throws LocalizedException When the result cannot be saved
     */
    public function verify(DomainInterface $domain): VerificationResult
    {
        $domainId = (int)$domain->getDomainId();
        $result = $this->check($domain);
        if ($result === VerificationResult::Verified) {
            // The resource verifies the domain only if it still has the name and the key that the check used.
            $this->domainResource->markVerified(
                $domainId,
                (string)$domain->getDomain(),
                (string)$domain->getVerificationKey()
            );
        } elseif ($result === VerificationResult::NotProven && $this->domainResource->markUnverified($domainId)) {
            $this->logger->warning(sprintf(
                'The SSO domain %s is no longer verified: no TXT record proves its ownership.',
                $domain->getDomain()
            ));
        }

        return $result;
    }

    /**
     * Tell if a TXT record of the domain has the expected value.
     *
     * @param DomainInterface $domain
     */
    private function check(DomainInterface $domain): VerificationResult
    {
        $expected = $domain->getVerificationRecord();
        $host = (string)$domain->getDomain();
        if ($expected === null || $host === '') {
            return VerificationResult::NotProven;
        }

        try {
            $records = $this->txtLookup->getRecords($host);
        } catch (TxtLookupException $exception) {
            $this->logger->warning(
                sprintf('The ownership check of the SSO domain %s could not be completed.', $host),
                ['exception' => $exception]
            );

            return VerificationResult::Inconclusive;
        }

        return array_any($records, static fn (string $record): bool => hash_equals($expected, trim($record)))
            ? VerificationResult::Verified
            : VerificationResult::NotProven;
    }
}

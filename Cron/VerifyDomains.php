<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Model\Domain;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\CollectionFactory;
use Visus\AdminSsoLogin\Service\Domain\OwnershipVerifier;

/**
 * Cron job that checks the ownership TXT record of each SSO domain.
 *
 * A domain that passes becomes verified, and SSO starts to use it. A domain whose DNS answer has no matching record
 * stops being verified, and SSO stops using it. A DNS query without a definitive answer, such as a time-out, changes
 * nothing. The failure of one domain does not stop the check of the others.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class VerifyDomains
{
    /**
     * @param CollectionFactory $collectionFactory
     * @param OwnershipVerifier $verifier
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly OwnershipVerifier $verifier,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Check each domain.
     */
    public function execute(): void
    {
        /** @var Domain $domain */
        foreach ($this->collectionFactory->create()->getItems() as $domain) {
            try {
                $this->verifier->verify($domain);
            } catch (Throwable $exception) {
                $this->logger->error(
                    sprintf('The ownership check of the SSO domain %s failed.', $domain->getDomain()),
                    ['exception' => $exception]
                );
            }
        }
    }
}

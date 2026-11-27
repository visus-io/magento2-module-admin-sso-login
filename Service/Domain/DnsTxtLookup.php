<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Domain;

use Psl\Async\CancellationTokenInterface;
use Psl\Async\TimeoutCancellationToken;
use Psl\DateTime\Duration;
use Psl\DNS\Exception\RuntimeException as DnsRuntimeException;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\TXTRecord;
use Psl\DNS\Response;
use Psl\DNS\ResponseCode;
use Psl\DNS\SystemResolver;
use Psl\Exception\ExceptionInterface;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Exception\TxtLookupException;
use Visus\AdminSsoLogin\Api\TxtLookupInterface;

/**
 * Reads the TXT records of a host name from the name servers of the server, with a time limit.
 *
 * The query asks for DNSSEC data first. When the name servers reject it or fail, the lookup sends the query again
 * without DNSSEC, inside the same time limit, and logs a warning. The lookup also logs if the name servers validated
 * the answer. This does not change the result, because most domains are not signed.
 */
readonly class DnsTxtLookup implements TxtLookupInterface
{
    /**
     * @param LoggerInterface $logger
     * @param int $timeoutSeconds The longest time the lookup may take, DNSSEC attempt included
     */
    public function __construct(
        private LoggerInterface $logger,
        private int $timeoutSeconds = 5
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getRecords(string $host): array
    {
        $cancellation = new TimeoutCancellationToken(Duration::seconds($this->timeoutSeconds));

        try {
            $response = $this->queryWithDnssec($host, $cancellation)
                ?? $this->query($host, false, $cancellation);
        } catch (ExceptionInterface $exception) {
            throw new TxtLookupException(
                sprintf('The DNS query of the TXT records of %s failed: %s', $host, $exception->getMessage()),
                0,
                $exception
            );
        }

        return match ($response->code) {
            ResponseCode::NoError => array_map(
                static fn (TXTRecord $record): string => $record->data,
                $response->getAnswerRecords(TXTRecord::class)
            ),
            ResponseCode::NonExistentDomain => [],
            default => throw new TxtLookupException(
                sprintf('The DNS query of the TXT records of %s failed: %s', $host, $response->code->value)
            ),
        };
    }

    /**
     * Query the TXT records with DNSSEC data.
     *
     * @param string $host
     * @param CancellationTokenInterface $cancellation
     * @return Response|null Null when the name servers reject or fail the DNSSEC query
     * @throws ExceptionInterface When the time limit runs out
     */
    private function queryWithDnssec(string $host, CancellationTokenInterface $cancellation): ?Response
    {
        try {
            $response = $this->query($host, true, $cancellation);
        } catch (DnsRuntimeException $exception) {
            $this->logger->warning(sprintf(
                'The DNSSEC query of the TXT records of %s failed, so it is sent again without DNSSEC. Check that the'
                . ' name servers of the server and the network allow DNSSEC queries, over TCP included: %s',
                $host,
                $exception->getMessage()
            ));

            return null;
        }

        if ($response->code === ResponseCode::FormatError || $response->code === ResponseCode::NotImplemented) {
            $this->logger->warning(sprintf(
                'The name servers rejected the DNSSEC query of the TXT records of %s (%s), so it is sent again without'
                . ' DNSSEC. The name servers of the server do not support DNSSEC.',
                $host,
                $response->code->value
            ));

            return null;
        }

        if ($response->authenticatedData) {
            $this->logger->info(sprintf('The name servers validated the TXT records of %s with DNSSEC.', $host));
        } else {
            $this->logger->notice(sprintf(
                'The name servers did not validate the TXT records of %s with DNSSEC. Either the domain is not signed'
                . ' or the name servers of the server do not validate DNSSEC.',
                $host
            ));
        }

        return $response;
    }

    /**
     * Query the TXT records of a host name.
     *
     * @param string $host
     * @param bool $dnssec True to ask for DNSSEC data
     * @param CancellationTokenInterface $cancellation
     * @return Response
     * @throws ExceptionInterface
     */
    private function query(string $host, bool $dnssec, CancellationTokenInterface $cancellation): Response
    {
        $resolver = new SystemResolver(dnssec: $dnssec);

        return $resolver->query($host, RecordType::TXT, $cancellation);
    }
}

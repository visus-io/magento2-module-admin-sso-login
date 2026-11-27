<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Double;

use LogicException;
use Visus\AdminSsoLogin\Api\Exception\TxtLookupException;
use Visus\AdminSsoLogin\Api\TxtLookupInterface;

/**
 * Answers TXT queries from a fixed list instead of the DNS, so tests do not depend on the network.
 */
class TxtLookup implements TxtLookupInterface
{
    /**
     * @var string[] The host names that the lookup was asked for, in order
     */
    public array $queries = [];

    /**
     * @param array<string,string[]> $records The TXT records, with the host name as the key
     * @param bool $fails True if each query fails, such as a DNS time-out
     * @param string[] $brokenHosts The host names whose query throws an unexpected error
     */
    public function __construct(
        public array $records = [],
        public bool $fails = false,
        public array $brokenHosts = []
    ) {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getRecords(string $host): array
    {
        $this->queries[] = $host;
        if (in_array($host, $this->brokenHosts, true)) {
            throw new LogicException(sprintf('Unexpected failure for %s.', $host));
        }

        if ($this->fails) {
            throw new TxtLookupException(sprintf('The DNS query of %s timed out.', $host));
        }

        return $this->records[$host] ?? [];
    }
}

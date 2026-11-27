<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Api;

use Visus\AdminSsoLogin\Api\Exception\TxtLookupException;

/**
 * Reads the TXT records of a host name from the DNS.
 *
 * @api
 */
interface TxtLookupInterface
{
    /**
     * Get the TXT records of a host name.
     *
     * A definitive answer returns the records: an empty list when the host has no TXT record or does not exist.
     *
     * @param string $host
     * @return string[] The value of each record, with the strings of a record joined
     * @throws TxtLookupException When the query gives no definitive answer, such as a time-out or a server failure
     */
    public function getRecords(string $host): array;
}

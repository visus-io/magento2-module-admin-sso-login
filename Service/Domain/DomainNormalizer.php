<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Domain;

/**
 * Normalizes and checks the email domains of SSO providers.
 */
readonly class DomainNormalizer
{
    /**
     * Normalize a domain for storage and lookup.
     *
     * Removes the whitespace at the two ends, a leading "@" and a trailing ".", and changes the domain to lowercase.
     *
     * @param string $domain
     */
    public function normalize(string $domain): string
    {
        return strtolower(rtrim(ltrim(trim($domain), '@'), '.'));
    }

    /**
     * Check that a normalized domain is a host name with at least two labels, such as "example.com".
     *
     * The filter accepts a host name of one label and a trailing dot. Thus this method checks the dots, and the caller
     * must normalize the value first.
     *
     * @param string $domain
     */
    public function isValid(string $domain): bool
    {
        return str_contains($domain, '.')
            && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}

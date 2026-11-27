<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Domain;

/**
 * The result of an ownership check of a domain.
 */
enum VerificationResult
{
    /**
     * A TXT record proves the ownership: the domain is verified.
     */
    case Verified;

    /**
     * The domain has no usable key, or the DNS answered without the record: the domain is not verified.
     */
    case NotProven;

    /**
     * The DNS query gave no definitive answer: the verification status did not change.
     */
    case Inconclusive;
}

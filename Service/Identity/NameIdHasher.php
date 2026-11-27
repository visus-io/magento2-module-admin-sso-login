<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Identity;

/**
 * Hashes the NameID of an identity for its unique lookup key.
 */
readonly class NameIdHasher
{
    /**
     * Hash a NameID.
     *
     * The hash keeps the comparison exact and case-sensitive for all column collations.
     *
     * @param string $nameId
     */
    public function hash(string $nameId): string
    {
        return hash('sha256', $nameId);
    }
}

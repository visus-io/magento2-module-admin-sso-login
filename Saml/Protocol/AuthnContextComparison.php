<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

/**
 * Comparison methods of a requested authentication context.
 */
enum AuthnContextComparison: string
{
    case Exact = 'exact';
    case Minimum = 'minimum';
    case Maximum = 'maximum';
    case Better = 'better';

    /**
     * Tell if a provider may use the comparison.
     *
     * A maximum comparison lets the IdP authenticate the user by a weaker class than the requested one.
     */
    public function isSupported(): bool
    {
        return $this !== self::Maximum;
    }
}

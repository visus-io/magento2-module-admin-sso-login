<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterface;

/**
 * Finds what an AuthnRequest is for.
 */
readonly class RequestPurposeResolver
{
    /**
     * Get the purpose of a request.
     *
     * @param AuthnRequestInterface $request
     */
    public function resolve(AuthnRequestInterface $request): RequestPurpose
    {
        return match (true) {
            $request->getTestAdminUserId() !== null => RequestPurpose::Test,
            $request->getReauthAdminUserId() !== null => RequestPurpose::Reauth,
            default => RequestPurpose::Login,
        };
    }
}

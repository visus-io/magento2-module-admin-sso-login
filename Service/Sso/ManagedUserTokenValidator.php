<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DateTimeZone;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\Data\UserToken;
use Magento\Integration\Api\UserTokenValidatorInterface;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;

/**
 * Refuses the admin token of a user that single sign-on manages, each time the REST, SOAP or GraphQL API reads it.
 *
 * A managed user cannot receive a token, because the password login refuses them. But a token from a time before SSO
 * managed the user works until it expires. This occurs, for example, when an admin adds the domain of the user later.
 * Magento only checks the expiry and the revocation of a token. This validator does not change the tokens of customers
 * and integrations.
 *
 * The exception is a token that the user received after a re-authentication at their identity provider, on the API
 * Tokens page. The table of these tokens names the user and the second of the iat claim. The validator accepts such a
 * token while the configuration lets users receive these tokens, until the lifetime of the module ends.
 */
readonly class ManagedUserTokenValidator implements UserTokenValidatorInterface
{
    /**
     * @param ManagedUser $managedUser
     * @param UserFactory $userFactory
     * @param UserResource $userResource
     * @param Config $config
     * @param ApiTokenResource $apiTokenResource
     */
    public function __construct(
        private ManagedUser $managedUser,
        private UserFactory $userFactory,
        private UserResource $userResource,
        private Config $config,
        private ApiTokenResource $apiTokenResource
    ) {
    }

    /**
     * Refuse the token when SSO manages its admin user.
     *
     * @param UserToken $token
     * @throws AuthorizationException
     */
    #[\Override]
    public function validate(UserToken $token): void
    {
        $context = $token->getUserContext();
        if ((int)$context->getUserType() !== UserContextInterface::USER_TYPE_ADMIN) {
            return;
        }

        $user = $this->userFactory->create();
        $this->userResource->load($user, (int)$context->getUserId());
        if (!$user->getId()) {
            return;
        }

        try {
            $isManaged = $this->managedUser->isManaged($user);
        } catch (LocalizedException) {
            // Without the linked identities, the validator refuses the token. It does not trust it.
            $isManaged = true;
        }

        if ($isManaged && !$this->isIssuedAfterReauth($token)) {
            throw new AuthorizationException(__('The admin user signs in through single sign-on.'));
        }
    }

    /**
     * Tell if the user received the token after a re-authentication, and the token has not reached its lifetime.
     *
     * @param UserToken $token
     */
    private function isIssuedAfterReauth(UserToken $token): bool
    {
        if (!$this->config->isApiTokenEnabled()) {
            return false;
        }

        $issuedAt = $token->getData()->getIssued()->setTimezone(new DateTimeZone('UTC'));

        try {
            return $this->apiTokenResource->isActive(
                (int)$token->getUserContext()->getUserId(),
                $issuedAt->format(ApiTokenResource::DATE_FORMAT)
            );
        } catch (LocalizedException) {
            // Without the table, the validator refuses the token. It does not trust it.
            return false;
        }
    }
}

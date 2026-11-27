<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ApiToken;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Integration\Api\UserTokenIssuerInterface;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenRevokerInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParametersFactory;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Api\EventsInterface;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;

/**
 * Issues an admin API token to an admin user that single sign-on manages, after a re-authentication.
 *
 * Magento issues an admin token for a username and a password. A user that SSO manages has no password, so the user
 * verifies their identity again at their identity provider instead. This proof is in the admin session, and the issue
 * uses it up, as an identity check does. The token is an ordinary admin token of Magento. ManagedUserTokenValidator
 * accepts it because the table records it, and refuses it after the lifetime of the module.
 *
 * This class does not use Magento\Integration\Model\AdminTokenService, because it checks the password, and
 * Magento_TwoFactorAuth adds a second factor to it. The re-authentication at the identity provider replaces both.
 */
readonly class TokenIssuer
{
    /**
     * @param Config $config
     * @param ManagedUser $managedUser
     * @param Reauth $reauth
     * @param SsoSession $ssoSession
     * @param UserTokenIssuerInterface $tokenIssuer
     * @param UserTokenReaderInterface $tokenReader
     * @param UserTokenRevokerInterface $tokenRevoker
     * @param UserTokenParametersFactory $tokenParametersFactory
     * @param ApiTokenResource $apiTokenResource
     * @param RemoteAddress $remoteAddress
     * @param EventManager $eventManager
     */
    public function __construct(
        private Config $config,
        private ManagedUser $managedUser,
        private Reauth $reauth,
        private SsoSession $ssoSession,
        private UserTokenIssuerInterface $tokenIssuer,
        private UserTokenReaderInterface $tokenReader,
        private UserTokenRevokerInterface $tokenRevoker,
        private UserTokenParametersFactory $tokenParametersFactory,
        private ApiTokenResource $apiTokenResource,
        private RemoteAddress $remoteAddress,
        private EventManager $eventManager
    ) {
    }

    /**
     * Issue a token to the admin user of the admin session.
     *
     * @param User $user The admin user of the admin session
     * @throws LocalizedException When the user cannot receive a token
     */
    public function issue(User $user): IssuedToken
    {
        $userId = (int)$user->getId();
        $this->checkAllowed($user);

        // The method uses up the proof only here. Thus a refusal above keeps the proof for a save that needs it.
        if (!$this->reauth->consume($userId)) {
            throw new AuthorizationException(
                __('Verify your identity with your identity provider, then create the token.')
            );
        }

        $context = new CustomUserContext($userId, UserContextInterface::USER_TYPE_ADMIN);
        $token = $this->tokenIssuer->create($context, $this->tokenParametersFactory->create());

        // The validator reads the token the same way, so the recorded times match the claims of the token.
        $data = $this->tokenReader->read($token)->getData();
        $utc = new DateTimeZone('UTC');
        $issuedAt = $data->getIssued()->setTimezone($utc);
        $expiresAt = min(
            $data->getExpires()->setTimezone($utc),
            $issuedAt->modify('+' . $this->config->getApiTokenLifetime() . ' minutes')
        );

        $providerId = $this->ssoSession->getProviderId() ?? $this->managedUser->getProviderIds($user)[0] ?? null;
        $this->apiTokenResource->record(
            $userId,
            $providerId,
            $issuedAt->format(ApiTokenResource::DATE_FORMAT),
            $expiresAt->format(ApiTokenResource::DATE_FORMAT),
            $this->remoteAddress->getRemoteAddress() ?: null
        );
        $this->eventManager->dispatch(EventsInterface::API_TOKEN_ISSUED, [
            'admin_user_id' => $userId,
            'provider_id' => $providerId,
            'expires_at' => $expiresAt,
        ]);

        return new IssuedToken($token, $expiresAt);
    }

    /**
     * Revoke all admin tokens of the admin user, and delete the records of the issued tokens.
     *
     * @param User $user
     * @throws LocalizedException
     */
    public function revokeAll(User $user): void
    {
        $this->revokeAllFor((int)$user->getId());
    }

    /**
     * Revoke all admin tokens of an admin user, and delete the records of the issued tokens.
     *
     * Magento revokes the tokens of a user, not one token. Thus this method also revokes the tokens that the user
     * received in another way, such as before single sign-on managed the user.
     *
     * @param int $adminUserId
     * @throws LocalizedException
     */
    public function revokeAllFor(int $adminUserId): void
    {
        $this->tokenRevoker->revokeFor(new CustomUserContext($adminUserId, UserContextInterface::USER_TYPE_ADMIN));
        $this->apiTokenResource->deleteForUser($adminUserId);
        $this->eventManager->dispatch(EventsInterface::API_TOKEN_REVOKED, ['admin_user_id' => $adminUserId]);
    }

    /**
     * Get the unexpired tokens of the admin user.
     *
     * @param User $user
     * @return array<int,array{issued_at:DateTimeImmutable,expires_at:DateTimeImmutable,ip_address:string|null}>
     * @throws LocalizedException
     */
    public function getActive(User $user): array
    {
        $utc = new DateTimeZone('UTC');

        return array_map(
            static fn (array $row): array => [
                'issued_at' => new DateTimeImmutable($row['issued_at'], $utc),
                'expires_at' => new DateTimeImmutable($row['expires_at'], $utc),
                'ip_address' => $row['ip_address'],
            ],
            $this->apiTokenResource->getActive((int)$user->getId())
        );
    }

    /**
     * Refuse when the feature is off, or when single sign-on does not manage the user.
     *
     * @param User $user
     * @throws LocalizedException
     */
    private function checkAllowed(User $user): void
    {
        if (!$this->config->isApiTokenEnabled()) {
            throw new AuthorizationException(__('API tokens for single sign-on accounts are turned off.'));
        }

        if (!$user->getId() || !$this->managedUser->isManaged($user)) {
            throw new AuthorizationException(
                __('Single sign-on does not manage this admin user. Request a token with your password instead.')
            );
        }
    }
}

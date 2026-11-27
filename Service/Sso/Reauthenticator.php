<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DateTimeImmutable;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\EventsInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;

/**
 * Consumes the SAML response of a re-authentication. It tells if the identity provider authenticated the logged in
 * admin user again, a short time before.
 *
 * The response must pass all checks of a login, and answer the re-authentication request of that admin user. It must
 * name the same user, and that user must have permission to log in. Each authentication statement must be recent,
 * because an identity provider can ignore ForceAuthn and answer from its own session. A re-authentication logs nobody
 * in, and creates, links or changes no admin user. Each attempt has a login log entry, marked as a re-authentication,
 * and dispatches EventsInterface::REAUTH_AFTER. An unexpected exception has neither: the ACS writes it to the system
 * log. The completion page decides if the admin session receives the proof, and it can still refuse a verified result.
 * See EventsInterface::REAUTH_AFTER.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class Reauthenticator
{
    /**
     * How old an authentication at the identity provider may be, in seconds, besides the clock skew.
     */
    public const int MAX_AGE = 300;

    /**
     * @param ResponseProcessor $responseProcessor
     * @param LoginLogger $loginLogger
     * @param EventManager $eventManager
     */
    public function __construct(
        private readonly ResponseProcessor $responseProcessor,
        private readonly LoginLogger $loginLogger,
        private readonly EventManager $eventManager
    ) {
    }

    /**
     * Verify the identity of an admin user with a response.
     *
     * @param string $code The code of the provider of the ACS URL
     * @param string $samlResponse
     * @param string $requestId The ID of the request that this browser started, from its cookie
     * @param int $adminUserId The admin user of the re-authentication request
     */
    public function verify(string $code, string $samlResponse, string $requestId, int $adminUserId): ReauthResult
    {
        $result = $this->check($code, $samlResponse, $requestId, $adminUserId);
        $this->eventManager->dispatch(EventsInterface::REAUTH_AFTER, [
            'result' => $result,
            'admin_user_id' => $result->adminUserId,
            'provider_id' => $result->providerId,
        ]);

        return $result;
    }

    /**
     * Check a response, and log the attempt.
     *
     * @param string $code
     * @param string $samlResponse
     * @param string $requestId
     * @param int $adminUserId
     */
    private function check(string $code, string $samlResponse, string $requestId, int $adminUserId): ReauthResult
    {
        try {
            $provider = $this->responseProcessor->getProvider($code);
        } catch (LoginException $exception) {
            $reason = $exception->getMessage();
            $this->loginLogger->log(null, null, null, $adminUserId, $reason, RequestPurpose::Reauth);

            return new ReauthResult($adminUserId, null, false, failureReason: $reason);
        }

        $providerId = (int)$provider->getProviderId();

        try {
            $response = $this->responseProcessor->process(
                $provider,
                $samlResponse,
                $requestId,
                RequestPurpose::Reauth,
                $adminUserId
            );
        } catch (ResponseFailure $failure) {
            $reason = $failure->getMessage();
            $this->loginLogger->log(
                $providerId,
                $failure->assertion?->subject?->nameId->value,
                null,
                $adminUserId,
                $reason,
                RequestPurpose::Reauth
            );

            return new ReauthResult($adminUserId, $providerId, false, failureReason: $reason);
        }

        try {
            $this->checkUser($response, $adminUserId);
            $this->checkRecent($response->assertion);
        } catch (LoginException|LocalizedException $exception) {
            $reason = $exception->getMessage();
            $this->loginLogger->logResponse($response, $adminUserId, $reason);

            return new ReauthResult($adminUserId, $providerId, false, failureReason: $reason);
        }

        $this->loginLogger->logResponse($response, $adminUserId, null);

        return new ReauthResult($adminUserId, $providerId, true, $response->isPhishingResistant);
    }

    /**
     * Refuse a response that names another admin user, or a user who may no longer log in.
     *
     * @param ProcessedResponse $response
     * @param int $adminUserId
     * @throws LoginException
     * @throws LocalizedException
     */
    private function checkUser(ProcessedResponse $response, int $adminUserId): void
    {
        $match = $this->responseProcessor->previewUser($response);

        // The reason of the refusal is the other user, also when a different check refuses the login of that user.
        if ($match->user !== null && (int)$match->user->getId() !== $adminUserId) {
            throw new LoginException('The identity provider authenticated another user.');
        }

        if ($match->outcome === UserMatchOutcome::Refused) {
            throw new LoginException((string)$match->reason);
        }

        if ($match->user === null) {
            throw new LoginException('The identity provider authenticated another user.');
        }
    }

    /**
     * Refuse an authentication at the identity provider that is not recent.
     *
     * @param Assertion $assertion
     * @throws LoginException
     */
    private function checkRecent(Assertion $assertion): void
    {
        $now = new DateTimeImmutable();
        $oldest = $now->modify('-' . (self::MAX_AGE + ResponseValidator::CLOCK_SKEW) . ' seconds');
        $newest = $now->modify('+' . ResponseValidator::CLOCK_SKEW . ' seconds');
        foreach ($assertion->authnStatements as $statement) {
            if ($statement->authnInstant < $oldest || $statement->authnInstant > $newest) {
                throw new LoginException(
                    'The identity provider did not authenticate the user again. The authentication is not recent.'
                );
            }
        }
    }
}

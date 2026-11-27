<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\EventsInterface;

/**
 * Consumes the SAML response of an SSO login, and logs the admin user in.
 *
 * Each attempt has a login log entry, with the reason of a failure, also when the ACS URL names no provider. Each
 * attempt also dispatches EventsInterface::LOGIN_SUCCESS or EventsInterface::LOGIN_FAILURE, after the log entry. An
 * exception that is not a LoginException or a LocalizedException, such as an error of an observer, has no log entry and
 * no event. The ACS writes it to the system log.
 */
readonly class AssertionConsumer
{
    /**
     * @param ResponseProcessor $responseProcessor
     * @param UserResolver $userResolver
     * @param AdminLogin $adminLogin
     * @param LoginLogger $loginLogger
     * @param EventManager $eventManager
     */
    public function __construct(
        private ResponseProcessor $responseProcessor,
        private UserResolver $userResolver,
        private AdminLogin $adminLogin,
        private LoginLogger $loginLogger,
        private EventManager $eventManager
    ) {
    }

    /**
     * Consume a response, and log its admin user in.
     *
     * @param string $code The code of the provider in the ACS URL
     * @param string $samlResponse The SAMLResponse parameter of the POST, base64-encoded
     * @param string|null $requestId The ID of the request that this browser started, from its cookie
     * @throws LoginException
     */
    public function consume(string $code, string $samlResponse, ?string $requestId): void
    {
        try {
            $provider = $this->responseProcessor->getProvider($code);
        } catch (LoginException $exception) {
            $this->loginLogger->log(null, null, null, null, $exception->getMessage());
            $this->dispatchFailure(null, null, null, null, $exception->getMessage());

            throw $exception;
        }

        try {
            $response = $this->responseProcessor->process($provider, $samlResponse, $requestId, RequestPurpose::Login);
        } catch (ResponseFailure $failure) {
            $nameId = $failure->assertion?->subject?->nameId->value;
            $this->loginLogger->log((int)$provider->getProviderId(), $nameId, null, null, $failure->getMessage());
            $this->dispatchFailure($provider, $nameId, null, null, $failure->getMessage());

            throw $failure;
        }

        $userId = null;

        try {
            $user = $this->userResolver->resolve($provider, $response->getNameId(), $response->resolved);
            $userId = (int)$user->getId();
            $this->adminLogin->login($user, $provider, $response->isPhishingResistant);
        } catch (LoginException|LocalizedException $exception) {
            $this->loginLogger->logResponse($response, $userId, $exception->getMessage());
            $this->dispatchFailure(
                $provider,
                $response->getNameId()->value,
                $response->email,
                $userId,
                $exception->getMessage()
            );

            throw $exception instanceof LoginException
                ? $exception
                : new LoginException($exception->getMessage(), 0, $exception);
        }

        $this->loginLogger->logResponse($response, $userId, null);
        $this->eventManager->dispatch(EventsInterface::LOGIN_SUCCESS, [
            'user' => $user,
            'provider' => $provider,
            'name_id' => $response->getNameId()->value,
            'email' => $response->email,
            'attributes' => $response->resolved,
            'is_phishing_resistant' => $response->isPhishingResistant,
        ]);
    }

    /**
     * Dispatch the event of a refused login.
     *
     * @param ProviderInterface|null $provider
     * @param string|null $nameId
     * @param string|null $email
     * @param int|null $adminUserId
     * @param string $reason
     */
    private function dispatchFailure(
        ?ProviderInterface $provider,
        ?string $nameId,
        ?string $email,
        ?int $adminUserId,
        string $reason
    ): void {
        $this->eventManager->dispatch(EventsInterface::LOGIN_FAILURE, [
            'provider' => $provider,
            'name_id' => $nameId,
            'email' => $email,
            'admin_user_id' => $adminUserId,
            'reason' => $reason,
        ]);
    }
}

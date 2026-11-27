<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use DateTimeImmutable;
use Magento\Framework\Exception\CouldNotSaveException;
use RuntimeException;
use Visus\AdminSsoLogin\Api\AuthnRequestRepositoryInterface;
use Visus\AdminSsoLogin\Api\Data\AuthnRequestInterfaceFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnRequest;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnRequestWriter;
use Visus\AdminSsoLogin\Saml\Protocol\NameIdPolicy;
use Visus\AdminSsoLogin\Saml\Protocol\RequestedAuthnContext;
use Visus\AdminSsoLogin\Saml\RedirectBinding;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\RequestSigningKey;

/**
 * Starts an SSO login: records an AuthnRequest, and returns the redirect that sends it to the identity provider.
 *
 * Each request sets ForceAuthn, so the identity provider authenticates the admin again, also when it has a session. A
 * test request records the admin user who tests the provider. Its response logs nobody in, so the provider can be
 * inactive. A re-authentication request records the logged in admin user who verifies their identity again. Its
 * response also logs nobody in. It lets the admin session of that user pass an identity check.
 */
readonly class AuthnRequestBuilder
{
    public const int LIFETIME = 600;

    /**
     * @param AuthnRequestRepositoryInterface $authnRequestRepository
     * @param AuthnRequestInterfaceFactory $authnRequestFactory
     * @param RequestSigningKey $requestSigningKey
     * @param Endpoints $endpoints
     * @param Settings $settings
     * @param AuthnRequestWriter $writer
     * @param RedirectBinding $redirectBinding
     */
    public function __construct(
        private AuthnRequestRepositoryInterface $authnRequestRepository,
        private AuthnRequestInterfaceFactory $authnRequestFactory,
        private RequestSigningKey $requestSigningKey,
        private Endpoints $endpoints,
        private Settings $settings,
        private AuthnRequestWriter $writer,
        private RedirectBinding $redirectBinding
    ) {
    }

    /**
     * Start a login at a provider.
     *
     * @param ProviderInterface $provider An active provider, or any provider for a test
     * @param RequestPurpose $purpose
     * @param int|null $adminUserId The admin user who tests the provider or verifies their identity again
     * @throws LoginException When the provider cannot take a login
     * @throws CouldNotSaveException
     */
    public function build(
        ProviderInterface $provider,
        RequestPurpose $purpose = RequestPurpose::Login,
        ?int $adminUserId = null
    ): LoginRedirect {
        $ssoUrl = (string)$provider->getIdpSsoUrl();
        if ($ssoUrl === '' || (string)$provider->getIdpEntityId() === '') {
            throw new LoginException('The identity provider has no IdP entity ID or SSO URL.');
        }

        if ($purpose !== RequestPurpose::Test && !$provider->isActive()) {
            throw new LoginException('The identity provider is inactive.');
        }

        $nameIdFormat = (string)$provider->getNameIdFormat();
        if (NameIdFormat::tryFrom($nameIdFormat)?->isSupported() === false) {
            throw new LoginException(
                sprintf(
                    'The provider requests the %s NameID format. The module does not support this format.',
                    $nameIdFormat
                )
            );
        }

        $settings = $this->settings->normalize($provider->getSettings());
        $privateKey = null;
        if ($settings[Settings::SIGN_AUTHN_REQUEST]) {
            $privateKey = $this->requestSigningKey->get()?->getPrivateKey();
            if ($privateKey === null) {
                throw new LoginException('There is no active service provider key to sign the request.');
            }
        }

        $now = new DateTimeImmutable();
        $requestId = '_' . bin2hex(random_bytes(20));
        $this->authnRequestRepository->save(
            $this->authnRequestFactory->create()
                ->setRequestId($requestId)
                ->setProviderId((int)$provider->getProviderId())
                ->setExpiresAt(gmdate('Y-m-d H:i:s', $now->getTimestamp() + self::LIFETIME))
                ->setTestAdminUserId($purpose === RequestPurpose::Test ? $adminUserId : null)
                ->setReauthAdminUserId($purpose === RequestPurpose::Reauth ? $adminUserId : null)
        );

        $classRefs = $settings[Settings::REQUESTED_AUTHN_CONTEXT];
        $xml = $this->writer->write(new AuthnRequest(
            $requestId,
            $now,
            destination: $ssoUrl,
            issuer: new NameId($this->endpoints->getEntityId($provider)),
            nameIdPolicy: new NameIdPolicy($nameIdFormat === '' ? null : $nameIdFormat, allowCreate: true),
            requestedAuthnContext: $classRefs === [] ? null : new RequestedAuthnContext(
                $classRefs,
                comparison: AuthnContextComparison::from($settings[Settings::AUTHN_CONTEXT_COMPARISON])
            ),
            forceAuthn: true,
            protocolBinding: Binding::HttpPost->value,
            assertionConsumerServiceUrl: $this->endpoints->getAcsUrl($provider)
        ));

        try {
            $url = $this->redirectBinding->getUrl(
                $ssoUrl,
                $xml,
                null,
                $privateKey,
                SignatureAlgorithm::from($settings[Settings::SIGNATURE_ALGORITHM])
            );
        } catch (RuntimeException $exception) {
            throw new LoginException($exception->getMessage(), 0, $exception);
        }

        return new LoginRedirect($requestId, $url);
    }
}

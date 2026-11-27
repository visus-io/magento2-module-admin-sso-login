<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Saml;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

/**
 * Tells the login form if an email domain logs in through SSO, and where its login starts.
 *
 * The form sends only the domain, never the username. The answer is the same for all users of a domain, so it does not
 * tell if an account exists. The action does not extend the admin action class, because the authentication plugin of
 * that class shows the login form.
 */
class Lookup implements HttpGetActionInterface, CsrfAwareActionInterface
{
    public const string DOMAIN_PARAM = 'domain';

    /**
     * @param RequestInterface $request
     * @param JsonFactory $jsonFactory
     * @param DomainRepositoryInterface $domainRepository
     * @param ProviderRepositoryInterface $providerRepository
     * @param Endpoints $endpoints
     * @param LoggerInterface $logger
     * @param DomainNormalizer $domainNormalizer
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly DomainRepositoryInterface $domainRepository,
        private readonly ProviderRepositoryInterface $providerRepository,
        private readonly Endpoints $endpoints,
        private readonly LoggerInterface $logger,
        private readonly DomainNormalizer $domainNormalizer
    ) {
    }

    /**
     * Answer if the domain logs in through SSO.
     *
     * The answer is also yes for a domain of an inactive provider. Its users must not log in with a password, and the
     * login action tells them that single sign-on is not available.
     */
    #[\Override]
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $domain = $this->domainNormalizer->normalize((string)$this->request->getParam(self::DOMAIN_PARAM));
        if (!$this->domainNormalizer->isValid($domain)) {
            return $result->setData(['sso' => false]);
        }

        try {
            $entity = $this->domainRepository->getByDomain($domain);
            $provider = $this->providerRepository->getById((int)$entity->getProviderId());

            return $result->setData(['sso' => true, 'url' => $this->endpoints->getLoginUrl($provider)]);
        } catch (LocalizedException) {
            return $result->setData(['sso' => false]);
        } catch (Throwable $exception) {
            $this->logger->error('The SSO domain lookup failed.', ['exception' => $exception]);

            return $result->setData(['sso' => false]);
        }
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Accept the request: a GET that only reads if a domain uses SSO needs no form key.
     *
     * @param RequestInterface $request
     */
    #[\Override]
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}

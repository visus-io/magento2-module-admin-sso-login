<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\ApiToken;

use IntlDateFormatter;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;
use Throwable;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;

/**
 * Issues an admin API token to the logged in admin user that single sign-on manages.
 *
 * The user verifies their identity at their identity provider first, and the issue uses up this proof. The response
 * contains the token one time. The module does not keep the token.
 */
class Create extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::api_token';
    public const string ROUTE = 'visus_sso/apitoken/create';

    /**
     * @param Context $context
     * @param TokenIssuer $tokenIssuer
     * @param TimezoneInterface $timezone
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly TokenIssuer $tokenIssuer,
        private readonly TimezoneInterface $timezone,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Issue the token.
     */
    #[\Override]
    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $result->setHeader('Cache-Control', 'no-store', true);

        /** @var User $user */
        $user = $this->_auth->getUser();

        try {
            $issued = $this->tokenIssuer->issue($user);
        } catch (LocalizedException $exception) {
            return $result->setData(['error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            $this->logger->error('The module cannot issue the SSO API token.', ['exception' => $exception]);

            return $result->setData(
                ['error' => (string)__('The module cannot create the token. Refer to the system log.')]
            );
        }

        return $result->setData([
            'token' => $issued->token,
            'expires_at' => $this->timezone->formatDateTime(
                $issued->expiresAt,
                IntlDateFormatter::MEDIUM,
                IntlDateFormatter::MEDIUM
            ),
        ]);
    }
}

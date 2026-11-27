<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Email\Model\BackendTemplate;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Visus\AdminSsoLogin\Model\Config;

/**
 * Emails the service provider certificate expiry notice to the configured recipients.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ExpiryMailer
{
    /**
     * @param Config $config
     * @param TransportBuilder $transportBuilder
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Config $config,
        private readonly TransportBuilder $transportBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Send the notice, in one email to every recipient.
     *
     * @param ExpiryStatus $status
     * @param string[] $recipients
     * @param string $keysUrl The admin URL of the service provider keys
     * @throws LocalizedException
     * @throws MailException
     */
    public function send(ExpiryStatus $status, array $recipients, string $keysUrl): void
    {
        $this->transportBuilder
            ->setTemplateIdentifier($this->config->getSpKeyExpiryEmailTemplate())
            ->setTemplateModel(BackendTemplate::class)
            ->setTemplateOptions(['area' => FrontNameResolver::AREA_CODE, 'store' => Store::DEFAULT_STORE_ID])
            ->setTemplateVars([
                'title' => (string)$status->getTitle(),
                'description' => (string)$status->getDescription(),
                'key_id' => $status->key->getKeyId(),
                'expires_at' => $status->expiresAt,
                'days_left' => max(0, $status->daysLeft),
                'is_expired' => $status->isExpired(),
                'keys_url' => $keysUrl,
                'store' => $this->storeManager->getStore(Store::DEFAULT_STORE_ID),
            ])
            ->setFromByScope($this->config->getSpKeyExpiryEmailIdentity(), Store::DEFAULT_STORE_ID);
        foreach ($recipients as $recipient) {
            $this->transportBuilder->addTo($recipient);
        }

        $this->transportBuilder->getTransport()->sendMessage();
    }
}

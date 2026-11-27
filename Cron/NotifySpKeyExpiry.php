<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Cron;

use Exception;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Notification\NotifierInterface;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryCheck;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryMailer;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\ExpiryStatus;

/**
 * Cron job that tells the admins when the service provider certificate expires soon or has expired.
 *
 * The job adds an admin notification and sends an email to the configured recipients, one time for each milestone. The
 * milestones are the start of the warning period, 7 days and 1 day before the expiry, and the expiry. A flag keeps the
 * milestones that the job reached, so a new run does not send a notice again. A new key resets the milestones.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class NotifySpKeyExpiry
{
    public const string FLAG_CODE = 'visus_admin_sso_sp_key_expiry_notice';

    /**
     * Days before the expiry that have a notice, besides the configured warning period. 0 is the expiry itself.
     */
    private const array MILESTONES = [7, 1, 0];

    /**
     * @param ExpiryCheck $expiryCheck
     * @param Config $config
     * @param FlagManager $flagManager
     * @param NotifierInterface $notifier
     * @param ExpiryMailer $mailer
     * @param UrlInterface $backendUrl
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ExpiryCheck $expiryCheck,
        private readonly Config $config,
        private readonly FlagManager $flagManager,
        private readonly NotifierInterface $notifier,
        private readonly ExpiryMailer $mailer,
        private readonly UrlInterface $backendUrl,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Send the notice of the milestone that the certificate reached, unless an earlier run sent it.
     */
    public function execute(): void
    {
        $status = $this->expiryCheck->get();
        if ($status === null) {
            return;
        }

        $milestone = $this->getMilestone($status);
        $state = $this->getState($status);
        $keysUrl = $this->getKeysUrl();

        if ($state['notified'] === null || $milestone < $state['notified']) {
            $title = (string)$status->getTitle();
            $description = (string)$status->getDescription();
            if ($status->isExpired()) {
                $this->notifier->addCritical($title, $description, $keysUrl);
            } else {
                $this->notifier->addMajor($title, $description, $keysUrl);
            }

            $state['notified'] = $milestone;
            $this->flagManager->saveFlag(self::FLAG_CODE, $state);
        }

        $recipients = $this->config->getSpKeyExpiryEmailRecipients();
        if ($recipients && ($state['emailed'] === null || $milestone < $state['emailed'])) {
            try {
                $this->mailer->send($status, $recipients, $keysUrl);
            } catch (Exception $exception) {
                // The next run tries the email again.
                $this->logger->error(
                    'Could not email the SSO service provider certificate expiry notice: ' . $exception->getMessage(),
                    ['exception' => $exception]
                );

                return;
            }

            $state['emailed'] = $milestone;
            $this->flagManager->saveFlag(self::FLAG_CODE, $state);
        }
    }

    /**
     * Get the lowest milestone that the certificate reached.
     *
     * @param ExpiryStatus $status
     */
    private function getMilestone(ExpiryStatus $status): int
    {
        $milestone = $this->config->getSpKeyExpiryWarningDays();
        foreach (self::MILESTONES as $days) {
            if ($status->daysLeft <= $days) {
                $milestone = min($milestone, $days);
            }
        }

        return $milestone;
    }

    /**
     * Get the milestones that earlier runs reached for the certificate, or a new state for a new certificate.
     *
     * @param ExpiryStatus $status
     * @return array{key_id: int|null, expires_at: string|null, notified: int|null, emailed: int|null}
     */
    private function getState(ExpiryStatus $status): array
    {
        $state = $this->flagManager->getFlagData(self::FLAG_CODE);
        $keyId = $status->key->getKeyId();
        $expiresAt = $status->key->getExpiresAt();
        if (!is_array($state)
            || ($state['key_id'] ?? null) !== $keyId
            || ($state['expires_at'] ?? null) !== $expiresAt
        ) {
            return ['key_id' => $keyId, 'expires_at' => $expiresAt, 'notified' => null, 'emailed' => null];
        }

        return [
            'key_id' => $keyId,
            'expires_at' => $expiresAt,
            'notified' => isset($state['notified']) ? (int)$state['notified'] : null,
            'emailed' => isset($state['emailed']) ? (int)$state['emailed'] : null,
        ];
    }

    /**
     * Get the admin URL of the service provider keys, without a secret key, as it opens from a notice.
     */
    private function getKeysUrl(): string
    {
        $this->backendUrl->turnOffSecretKey();

        try {
            return $this->backendUrl->getUrl('visus_sso/spkey/index');
        } finally {
            $this->backendUrl->turnOnSecretKey();
        }
    }
}

<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Header;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Psr\Log\LoggerInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterface;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterfaceFactory;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;

/**
 * Writes the login log entry of an SSO login attempt.
 */
readonly class LoginLogger
{
    private const int MAX_LENGTH = 255;
    private const int MAX_NAME_ID_LENGTH = 1024;

    /**
     * @param LoginLogRepositoryInterface $loginLogRepository
     * @param LoginLogInterfaceFactory $loginLogFactory
     * @param RemoteAddress $remoteAddress
     * @param Header $httpHeader
     * @param LoggerInterface $logger
     */
    public function __construct(
        private LoginLogRepositoryInterface $loginLogRepository,
        private LoginLogInterfaceFactory $loginLogFactory,
        private RemoteAddress $remoteAddress,
        private Header $httpHeader,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Record a login attempt.
     *
     * If the module cannot write the log, the login continues. The error goes to the system log.
     *
     * @param int|null $providerId
     * @param string|null $nameId
     * @param string|null $email
     * @param int|null $adminUserId
     * @param string|null $failureReason Null for a successful login
     * @param RequestPurpose $purpose A test or a re-authentication logs nobody in
     */
    public function log(
        ?int $providerId,
        ?string $nameId,
        ?string $email,
        ?int $adminUserId,
        ?string $failureReason,
        RequestPurpose $purpose = RequestPurpose::Login
    ): void {
        $remoteAddress = $this->remoteAddress->getRemoteAddress();
        $entry = $this->loginLogFactory->create()
            ->setProviderId($providerId)
            ->setNameId($this->truncate($nameId, self::MAX_NAME_ID_LENGTH))
            ->setEmail($this->truncate($email, self::MAX_LENGTH))
            ->setAdminUserId($adminUserId)
            ->setStatus($failureReason === null ? LoginLogInterface::STATUS_SUCCESS : LoginLogInterface::STATUS_FAILURE)
            ->setFailureReason($this->truncate($failureReason, self::MAX_LENGTH))
            ->setIpAddress(is_string($remoteAddress) ? $remoteAddress : null)
            ->setUserAgent($this->truncate($this->httpHeader->getHttpUserAgent(), self::MAX_LENGTH))
            ->setIsTest($purpose === RequestPurpose::Test)
            ->setIsReauth($purpose === RequestPurpose::Reauth);

        try {
            $this->loginLogRepository->save($entry);
        } catch (LocalizedException $exception) {
            $this->logger->error('The module cannot save the SSO login log entry.', ['exception' => $exception]);
        }
    }

    /**
     * Record an attempt after the processor read and checked its response.
     *
     * @param ProcessedResponse $response
     * @param int|null $adminUserId
     * @param string|null $failureReason Null for a successful attempt
     */
    public function logResponse(ProcessedResponse $response, ?int $adminUserId, ?string $failureReason): void
    {
        $this->log(
            (int)$response->provider->getProviderId(),
            $response->getNameId()->value,
            $response->email,
            $adminUserId,
            $failureReason,
            $response->purpose
        );
    }

    /**
     * Cut a value to a column length.
     *
     * @param string|null $value
     * @param int $length
     */
    private function truncate(?string $value, int $length): ?string
    {
        return $value === null || $value === '' ? null : mb_substr($value, 0, $length);
    }
}

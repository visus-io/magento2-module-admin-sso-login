<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Cron;

use Magento\Cron\Model\ConfigInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Visus\AdminSsoLogin\Api\DomainLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ProviderLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyLogRepositoryInterface;
use Visus\AdminSsoLogin\Cron\CleanLog;
use Visus\AdminSsoLogin\Cron\RepairAuditTriggers;
use Visus\AdminSsoLogin\Cron\VerifyDomains;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain\AuditTriggers as DomainAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditTriggers as ProviderAuditTriggers;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey\AuditTriggers as SpKeyAuditTriggers;

/**
 * Integration tests of the classes and virtual types that the cron jobs run.
 */
class CronWiringTest extends TestCase
{
    /**
     * @return array<string,array{string,class-string,string}>
     */
    public static function cleanLogProvider(): array
    {
        return [
            'login log' => [
                'visus_admin_sso_clean_login_log',
                LoginLogRepositoryInterface::class,
                Config::XML_PATH_LOGIN_LOG_LIFETIME,
            ],
            'provider log' => [
                'visus_admin_sso_clean_provider_log',
                ProviderLogRepositoryInterface::class,
                Config::XML_PATH_PROVIDER_LOG_LIFETIME,
            ],
            'domain log' => [
                'visus_admin_sso_clean_domain_log',
                DomainLogRepositoryInterface::class,
                Config::XML_PATH_DOMAIN_LOG_LIFETIME,
            ],
            'SP key log' => [
                'visus_admin_sso_clean_sp_key_log',
                ServiceProviderKeyLogRepositoryInterface::class,
                Config::XML_PATH_SP_KEY_LOG_LIFETIME,
            ],
        ];
    }

    /**
     * @param string $jobName
     * @param class-string $repositoryInterface
     * @param string $lifetimePath
     */
    #[DataProvider('cleanLogProvider')]
    public function testCleanLogJobUsesItsRepositoryAndLifetime(
        string $jobName,
        string $repositoryInterface,
        string $lifetimePath
    ): void {
        $cron = $this->createJobInstance($jobName);

        $this->assertInstanceOf(CleanLog::class, $cron);
        $this->assertInstanceOf($repositoryInterface, $this->getProperty($cron, 'logRepository'));
        $this->assertSame($lifetimePath, $this->getProperty($cron, 'lifetimePath'));
    }

    /**
     * @return array<string,array{string,class-string,string}>
     */
    public static function repairProvider(): array
    {
        return [
            'provider' => ['visus_admin_sso_repair_provider_audit_triggers', ProviderAuditTriggers::class, 'provider'],
            'domain' => ['visus_admin_sso_repair_domain_audit_triggers', DomainAuditTriggers::class, 'domain'],
            'SP key' => [
                'visus_admin_sso_repair_sp_key_audit_triggers',
                SpKeyAuditTriggers::class,
                'service provider key',
            ],
        ];
    }

    /**
     * @param string $jobName
     * @param class-string $auditTriggersClass
     * @param string $entityLabel
     */
    #[DataProvider('repairProvider')]
    public function testRepairJobUsesItsTriggers(string $jobName, string $auditTriggersClass, string $entityLabel): void
    {
        $cron = $this->createJobInstance($jobName);

        $this->assertInstanceOf(RepairAuditTriggers::class, $cron);
        $this->assertInstanceOf($auditTriggersClass, $this->getProperty($cron, 'auditTriggers'));
        $this->assertSame($entityLabel, $this->getProperty($cron, 'entityLabel'));
    }

    public function testVerifyDomainsJobIsConfigured(): void
    {
        $this->assertInstanceOf(VerifyDomains::class, $this->createJobInstance('visus_admin_sso_verify_domains'));
    }

    /**
     * Create the instance of a cron job, as the cron does.
     *
     * @param string $jobName
     */
    private function createJobInstance(string $jobName): object
    {
        $objectManager = Bootstrap::getObjectManager();
        $job = $objectManager->get(ConfigInterface::class)->getJobs()['default'][$jobName] ?? null;
        $this->assertIsArray($job, sprintf('The "%s" cron job is not configured.', $jobName));

        return $objectManager->create($job['instance']);
    }

    /**
     * Get a private property of a cron job.
     *
     * @param object $cron
     * @param string $name
     * @return mixed
     */
    private function getProperty(object $cron, string $name): mixed
    {
        return new ReflectionProperty($cron, $name)->getValue($cron);
    }
}

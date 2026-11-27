<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Cron;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\LogRetentionInterface;
use Visus\AdminSsoLogin\Cron\CleanLog;
use Visus\AdminSsoLogin\Model\Config;

class CleanLogTest extends TestCase
{
    public function testExecuteDeletesEntriesOlderThanConfiguredLifetime(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getLogLifetime')->with(Config::XML_PATH_DOMAIN_LOG_LIFETIME)->willReturn(730);

        $repository = $this->createMock(LogRetentionInterface::class);

        $repository->expects($this->once())->method('deleteOlderThan')->with(730);

        new CleanLog($config, $repository, Config::XML_PATH_DOMAIN_LOG_LIFETIME)->execute();
    }

    public function testExecuteKeepsEverythingWhenLifetimeIsZero(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('getLogLifetime')->willReturn(0);

        $repository = $this->createMock(LogRetentionInterface::class);

        $repository->expects($this->never())->method('deleteOlderThan');

        new CleanLog($config, $repository, Config::XML_PATH_LOGIN_LOG_LIFETIME)->execute();
    }
}

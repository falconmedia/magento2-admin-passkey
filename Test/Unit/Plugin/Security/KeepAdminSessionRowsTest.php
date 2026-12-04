<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Plugin\Security;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Plugin\Security\KeepAdminSessionRows;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Security\Model\AdminSessionInfo;
use Magento\Security\Model\AdminSessionsManager;
use Magento\Security\Model\ConfigInterface as SecurityConfig;
use Magento\Security\Model\ResourceModel\AdminSessionInfo as AdminSessionInfoResource;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for the admin_user_session retention.
 */
class KeepAdminSessionRowsTest extends TestCase
{
    private const NOW = 1_700_000_000;

    /**
     * @var array<int,array<string,mixed>>
     */
    private array $deletes = [];

    public function testNativeCleanupRunsForLifetimesUpToOneDay(): void
    {
        $proceeded = false;
        $plugin = $this->plugin(3600, false, 0);

        $plugin->aroundCleanExpiredSessions(
            $this->createMock(AdminSessionsManager::class),
            function () use (&$proceeded) {
                $proceeded = true;
            }
        );

        $this->assertTrue($proceeded);
        $this->assertSame([], $this->deletes);
    }

    public function testEndedSessionsGoAfterOneDayAndSignedInSessionsAfterTheTrustedLifetime(): void
    {
        $week = 7 * 86400;
        $plugin = $this->plugin(3600, true, $week);

        $plugin->aroundCleanExpiredSessions(
            $this->createMock(AdminSessionsManager::class),
            function () {
                $this->fail('Native cleanup must not run with a longer retention.');
            }
        );

        $this->assertSame([
            [
                'updated_at < ?' => gmdate('Y-m-d H:i:s', self::NOW - 86400),
                'status <> ?' => AdminSessionInfo::LOGGED_IN,
            ],
            ['updated_at < ?' => gmdate('Y-m-d H:i:s', self::NOW - $week)],
        ], $this->deletes);
    }

    public function testTrustedLifetimeIsIgnoredWhenTrustedDevicesAreDisabled(): void
    {
        $proceeded = false;
        $plugin = $this->plugin(3600, false, 7 * 86400);

        $plugin->aroundCleanExpiredSessions(
            $this->createMock(AdminSessionsManager::class),
            function () use (&$proceeded) {
                $proceeded = true;
            }
        );

        $this->assertTrue($proceeded);
    }

    private function plugin(int $adminLifetime, bool $trustedEnabled, int $trustedLifetime): KeepAdminSessionRows
    {
        $config = $this->createMock(ConfigProvider::class);
        $config->method('isTrustedDevicesEnabled')->willReturn($trustedEnabled);
        $config->method('getTrustedDeviceSessionLifetime')->willReturn($trustedLifetime);

        $securityConfig = $this->createMock(SecurityConfig::class);
        $securityConfig->method('getAdminSessionLifetime')->willReturn($adminLifetime);

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('delete')->willReturnCallback(function (string $table, array $where) {
            $this->assertSame('admin_user_session', $table);
            $this->deletes[] = $where;
            return 0;
        });
        $resource = $this->createMock(AdminSessionInfoResource::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getMainTable')->willReturn('admin_user_session');

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);
        $dateTime->method('gmtDate')->willReturnCallback(
            fn (?string $format, $input) => gmdate((string) $format, (int) $input)
        );

        return new KeepAdminSessionRows($config, $securityConfig, $resource, $dateTime);
    }
}

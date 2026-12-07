<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\Security;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Security\Model\AdminSessionInfo;
use Magento\Security\Model\AdminSessionsManager;
use Magento\Security\Model\ConfigInterface as SecurityConfig;
use Magento\Security\Model\ResourceModel\AdminSessionInfo as AdminSessionInfoResource;

/**
 * Keep admin_user_session rows as long as the configured session lifetimes.
 *
 * Magento_Security's daily cron deletes rows not updated for one day
 * ({@see AdminSessionsManager::ADMIN_SESSION_LIFETIME}), whatever the Admin
 * Session Lifetime is. An idle session is then logged out after 24 hours even
 * when the lifetime is set to, for example, one week. This plugin keeps rows for
 * the longest of: one day, Magento's Admin Session Lifetime and (when trusted
 * devices are enabled) the trusted-device session lifetime. With lifetimes of one
 * day or less the native cleanup runs unchanged.
 *
 * Only rows of sessions that are still signed in need the longer retention. Rows
 * of ended sessions (logged out, replaced by another login, terminated) are still
 * deleted after one day, as in core, so the table does not grow on busy
 * installations.
 */
class KeepAdminSessionRows
{
    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly SecurityConfig $securityConfig,
        private readonly AdminSessionInfoResource $sessionResource,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Use the longer retention when a configured lifetime exceeds one day.
     *
     * @param AdminSessionsManager $subject
     * @param callable $proceed
     * @return AdminSessionsManager
     */
    public function aroundCleanExpiredSessions(AdminSessionsManager $subject, callable $proceed)
    {
        $retention = max(
            (int) $this->securityConfig->getAdminSessionLifetime(),
            $this->configProvider->isTrustedDevicesEnabled()
                ? $this->configProvider->getTrustedDeviceSessionLifetime()
                : 0
        );

        if ($retention <= AdminSessionsManager::ADMIN_SESSION_LIFETIME) {
            return $proceed();
        }

        $now = $this->dateTime->gmtTimestamp();
        $connection = $this->sessionResource->getConnection();
        $table = $this->sessionResource->getMainTable();

        // Ended sessions: same one-day retention as core.
        $connection->delete($table, [
            'updated_at < ?' => $this->formatDate($now - AdminSessionsManager::ADMIN_SESSION_LIFETIME),
            'status <> ?' => AdminSessionInfo::LOGGED_IN,
        ]);
        // Signed-in sessions: kept for the longest configured lifetime.
        $connection->delete($table, [
            'updated_at < ?' => $this->formatDate($now - $retention),
        ]);

        return $subject;
    }

    /**
     * Format a UTC timestamp like core's deleteSessionsOlderThen().
     *
     * @param int $timestamp
     * @return string
     */
    private function formatDate(int $timestamp): string
    {
        return $this->dateTime->gmtDate('Y-m-d H:i:s', $timestamp);
    }
}

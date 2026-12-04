<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\Security;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Security\Model\AdminSessionsManager;
use Magento\Security\Model\ConfigInterface as SecurityConfig;
use Magento\Security\Model\ResourceModel\AdminSessionInfo\CollectionFactory;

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
 */
class KeepAdminSessionRows
{
    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly SecurityConfig $securityConfig,
        private readonly CollectionFactory $collectionFactory,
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

        $this->collectionFactory->create()->deleteSessionsOlderThen(
            $this->dateTime->gmtTimestamp() - $retention
        );

        return $subject;
    }
}

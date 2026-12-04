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
use Magento\Security\Model\ResourceModel\AdminSessionInfo\CollectionFactory;

/**
 * Keep admin_user_session rows long enough for the trusted-device session lifetime.
 *
 * Magento_Security's daily cron deletes rows not updated for one day
 * ({@see AdminSessionsManager::ADMIN_SESSION_LIFETIME}). When the configured
 * trusted-device lifetime is longer, rows are kept for that lifetime instead, so
 * an idle session on a trusted device is not logged out by the cleanup. Otherwise
 * the native cleanup runs unchanged.
 */
class KeepTrustedDeviceSessionRows
{
    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly CollectionFactory $collectionFactory,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Use the longer retention when the trusted-device lifetime exceeds one day.
     *
     * @param AdminSessionsManager $subject
     * @param callable $proceed
     * @return AdminSessionsManager
     */
    public function aroundCleanExpiredSessions(AdminSessionsManager $subject, callable $proceed)
    {
        $retention = $this->configProvider->isTrustedDevicesEnabled()
            ? $this->configProvider->getTrustedDeviceSessionLifetime()
            : 0;

        if ($retention <= AdminSessionsManager::ADMIN_SESSION_LIFETIME) {
            return $proceed();
        }

        $this->collectionFactory->create()->deleteSessionsOlderThen(
            $this->dateTime->gmtTimestamp() - $retention
        );

        return $subject;
    }
}

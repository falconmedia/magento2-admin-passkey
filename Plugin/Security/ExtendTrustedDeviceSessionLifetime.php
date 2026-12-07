<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\Security;

use FalconMedia\AdminPasskey\Model\TrustedDevice\TrustedSessionLifetime;
use Magento\Security\Model\ConfigInterface;

/**
 * Use the trusted-device lifetime for Magento_Security's Admin session expiry checks.
 *
 * Registered in the adminhtml area only, so cron and CLI (for example the
 * expired-session cleanup) keep using Magento's configured lifetime.
 */
class ExtendTrustedDeviceSessionLifetime
{
    public function __construct(
        private readonly TrustedSessionLifetime $trustedSessionLifetime
    ) {
    }

    /**
     * Return the longer trusted-device lifetime when it applies to this request.
     *
     * @param ConfigInterface $subject
     * @param int|string|null $result
     * @return int
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetAdminSessionLifetime(ConfigInterface $subject, $result): int
    {
        return $this->trustedSessionLifetime->resolve((int) $result);
    }
}

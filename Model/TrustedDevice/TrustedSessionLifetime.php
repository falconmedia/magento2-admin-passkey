<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\TrustedDevice;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use Magento\Backend\Model\Auth\Session as AdminAuthSession;
use Psr\Log\LoggerInterface;

/**
 * Resolve the Admin session lifetime for the current request.
 *
 * On a valid, active trusted device that belongs to the signed-in admin, the
 * configured trusted-device lifetime is used when it is longer than Magento's
 * own Admin session lifetime. In every other case (no or foreign device cookie,
 * revoked or expired device, feature off, no admin signed in) Magento's lifetime
 * stays in force. The result is memoised per request.
 *
 * @internal Admin-only support; not part of a public web API contract.
 */
class TrustedSessionLifetime
{
    /**
     * Memoised extended lifetime in seconds (0 = not extended), per admin user id.
     *
     * @var array<int,int>
     */
    private array $resolved = [];

    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly TrustedDeviceManagerInterface $trustedDeviceManager,
        private readonly AdminAuthSession $authSession,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Lifetime in seconds to apply, given Magento's native Admin session lifetime.
     *
     * @param int $nativeLifetime
     * @return int
     */
    public function resolve(int $nativeLifetime): int
    {
        $extended = $this->getExtendedLifetime();

        return $extended > $nativeLifetime ? $extended : $nativeLifetime;
    }

    /**
     * Extended lifetime in seconds for the current request, or 0 when it does not apply.
     *
     * @return int
     */
    public function getExtendedLifetime(): int
    {
        try {
            $user = $this->authSession->getUser();
            $adminUserId = $user !== null ? (int) $user->getId() : 0;
            if ($adminUserId <= 0) {
                return 0;
            }

            if (!array_key_exists($adminUserId, $this->resolved)) {
                $this->resolved[$adminUserId] = $this->compute($adminUserId);
            }

            return $this->resolved[$adminUserId];
        } catch (\Throwable $e) {
            // Fail closed: never extend a session when the device cannot be verified.
            $this->logger->warning('AdminPasskey trusted session lifetime check failed: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Compute the extended lifetime for an admin user.
     *
     * @param int $adminUserId
     * @return int
     */
    private function compute(int $adminUserId): int
    {
        if (!$this->configProvider->isTrustedDevicesEnabled()) {
            return 0;
        }

        $lifetime = $this->configProvider->getTrustedDeviceSessionLifetime();
        if ($lifetime <= 0) {
            return 0;
        }

        return $this->trustedDeviceManager->isCurrentRequestTrusted($adminUserId) ? $lifetime : 0;
    }
}

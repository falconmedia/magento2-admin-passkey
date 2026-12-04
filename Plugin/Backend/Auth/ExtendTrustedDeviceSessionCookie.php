<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\Backend\Auth;

use FalconMedia\AdminPasskey\Model\TrustedDevice\TrustedSessionLifetime;
use Magento\Backend\Model\Auth\Session as AdminAuthSession;
use Magento\Backend\Model\Session\AdminConfig;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Keep the Admin session cookie alive for the trusted-device lifetime.
 *
 * Native {@see AdminAuthSession::prolong()} re-issues the session cookie with
 * Magento's Admin session lifetime. On a trusted device of the signed-in admin the
 * cookie is re-issued once more with the longer lifetime; the later Set-Cookie
 * header wins in the browser. Nothing changes when the lifetime is not extended.
 */
class ExtendTrustedDeviceSessionCookie
{
    public function __construct(
        private readonly TrustedSessionLifetime $trustedSessionLifetime,
        private readonly CookieManagerInterface $cookieManager,
        private readonly CookieMetadataFactory $cookieMetadataFactory,
        private readonly AdminConfig $sessionConfig,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Re-issue the session cookie with the extended lifetime when it applies.
     *
     * @param AdminAuthSession $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterProlong(AdminAuthSession $subject, $result)
    {
        try {
            if (!$subject->isLoggedIn()) {
                return $result;
            }

            $lifetime = $this->trustedSessionLifetime->getExtendedLifetime();
            if ($lifetime <= 0) {
                return $result;
            }

            $cookieValue = $this->cookieManager->getCookie($subject->getName());
            if (!is_string($cookieValue) || $cookieValue === '') {
                return $result;
            }

            $metadata = $this->cookieMetadataFactory->createPublicCookieMetadata()
                ->setDuration($lifetime)
                ->setPath($this->sessionConfig->getCookiePath())
                ->setDomain($this->sessionConfig->getCookieDomain())
                ->setSecure($this->sessionConfig->getCookieSecure())
                ->setHttpOnly($this->sessionConfig->getCookieHttpOnly())
                ->setSameSite($this->sessionConfig->getCookieSameSite());
            $this->cookieManager->setPublicCookie($subject->getName(), $cookieValue, $metadata);
        } catch (\Throwable $e) {
            $this->logger->warning('AdminPasskey trusted session cookie could not be extended: ' . $e->getMessage());
        }

        return $result;
    }
}

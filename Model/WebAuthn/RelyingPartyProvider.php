<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\WebAuthn;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Resolves the effective WebAuthn relying party identity (rpId, name, origin).
 *
 * Configured values win; when a value is left empty the rpId/origin are derived
 * from the Admin base URL so a correct default works out of the box. rpId and
 * origin are validated during verification (workflow Step 10).
 *
 * @internal Admin-only WebAuthn support; not part of a public web API contract.
 */
class RelyingPartyProvider
{
    private const XML_PATH_USE_CUSTOM_ADMIN_URL = 'admin/url/use_custom';
    private const XML_PATH_CUSTOM_ADMIN_URL = 'admin/url/custom';

    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Effective relying party display name.
     */
    public function getName(): string
    {
        $name = $this->configProvider->getRelyingPartyName();
        if ($name !== '') {
            return $name;
        }

        $company = $this->configProvider->getBrandingCompanyName();
        return $company !== '' ? $company : $this->getId();
    }

    /**
     * Effective relying party id (registrable domain / rpId).
     */
    public function getId(): string
    {
        $configured = $this->configProvider->getRelyingPartyId();
        if ($configured !== '') {
            return $configured;
        }

        $host = parse_url($this->getBaseUrl(), PHP_URL_HOST);
        return is_string($host) && $host !== '' ? $host : 'localhost';
    }

    /**
     * Effective expected origin (scheme://host[:port]).
     */
    public function getOrigin(): string
    {
        $configured = $this->configProvider->getExpectedOrigin();
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $baseUrl = $this->getBaseUrl();
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || empty($parts['host'])) {
            return 'https://' . $this->getId();
        }

        $scheme = $parts['scheme'] ?? 'https';
        $origin = $scheme . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    /**
     * Base URL of the Admin, where every ceremony runs.
     *
     * The admin store is used because getStore() resolves to the default store view,
     * whose domain differs from the Admin domain in a multi-website setup.
     */
    private function getBaseUrl(): string
    {
        if ($this->scopeConfig->isSetFlag(self::XML_PATH_USE_CUSTOM_ADMIN_URL)) {
            $custom = (string) $this->scopeConfig->getValue(self::XML_PATH_CUSTOM_ADMIN_URL);
            if ($custom !== '') {
                return $custom;
            }
        }

        try {
            $store = $this->storeManager->getStore(Store::ADMIN_CODE);
            if ($store instanceof Store) {
                return (string) $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true);
            }
        } catch (\Throwable) {
            return '';
        }

        return '';
    }
}

<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\WebAuthn;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\WebAuthn\RelyingPartyProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RelyingPartyProviderTest extends TestCase
{
    /** @var ConfigProvider&MockObject */
    private ConfigProvider $configProvider;

    /** @var StoreManagerInterface&MockObject */
    private StoreManagerInterface $storeManager;

    /** @var ScopeConfigInterface&MockObject */
    private ScopeConfigInterface $scopeConfig;

    /** @var RelyingPartyProvider */
    private RelyingPartyProvider $provider;

    protected function setUp(): void
    {
        $this->configProvider = $this->createMock(ConfigProvider::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->provider = new RelyingPartyProvider($this->configProvider, $this->storeManager, $this->scopeConfig);
    }

    public function testDerivesRpIdFromAdminStoreNotDefaultStoreView(): void
    {
        $adminStore = $this->createMock(Store::class);
        $adminStore->method('getBaseUrl')->willReturn('https://admin.example.com/');

        $this->storeManager->expects(self::atLeastOnce())
            ->method('getStore')
            ->with(Store::ADMIN_CODE)
            ->willReturn($adminStore);

        self::assertSame('admin.example.com', $this->provider->getId());
        self::assertSame('https://admin.example.com', $this->provider->getOrigin());
    }

    public function testCustomAdminUrlWins(): void
    {
        $this->scopeConfig->method('isSetFlag')->with('admin/url/use_custom')->willReturn(true);
        $this->scopeConfig->method('getValue')->with('admin/url/custom')->willReturn('https://backend.example.com/');
        $this->storeManager->expects(self::never())->method('getStore');

        self::assertSame('backend.example.com', $this->provider->getId());
        self::assertSame('https://backend.example.com', $this->provider->getOrigin());
    }

    public function testConfiguredValuesWin(): void
    {
        $this->configProvider->method('getRelyingPartyId')->willReturn('example.com');
        $this->configProvider->method('getExpectedOrigin')->willReturn('https://www.example.com/');

        self::assertSame('example.com', $this->provider->getId());
        self::assertSame('https://www.example.com', $this->provider->getOrigin());
    }
}

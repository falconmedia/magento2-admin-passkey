<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\TrustedDevice;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\TrustedDevice\TrustedDeviceManagerInterface;
use FalconMedia\AdminPasskey\Model\TrustedDevice\TrustedSessionLifetime;
use FalconMedia\AdminPasskey\Test\Unit\Stub\AdminAuthSessionStub;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit test for the trusted-device Admin session lifetime.
 */
class TrustedSessionLifetimeTest extends TestCase
{
    private const NATIVE = 900;

    private ConfigProvider&MockObject $configProvider;

    private TrustedDeviceManagerInterface&MockObject $deviceManager;

    private AdminAuthSessionStub&MockObject $authSession;

    private TrustedSessionLifetime $lifetime;

    protected function setUp(): void
    {
        $this->configProvider = $this->createMock(ConfigProvider::class);
        $this->deviceManager = $this->createMock(TrustedDeviceManagerInterface::class);
        $this->authSession = $this->getMockBuilder(AdminAuthSessionStub::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getUser'])
            ->getMock();

        $this->lifetime = new TrustedSessionLifetime(
            $this->configProvider,
            $this->deviceManager,
            $this->authSession,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testTrustedDeviceGetsLongerLifetime(): void
    {
        $this->signedIn(7);
        $this->configure(true, 28800);
        $this->deviceManager->expects($this->once())->method('isCurrentRequestTrusted')->with(7)->willReturn(true);

        $this->assertSame(28800, $this->lifetime->resolve(self::NATIVE));
        // Memoised: the device is checked only once per request.
        $this->assertSame(28800, $this->lifetime->resolve(self::NATIVE));
    }

    public function testUntrustedDeviceKeepsNativeLifetime(): void
    {
        $this->signedIn(7);
        $this->configure(true, 28800);
        $this->deviceManager->method('isCurrentRequestTrusted')->willReturn(false);

        $this->assertSame(self::NATIVE, $this->lifetime->resolve(self::NATIVE));
    }

    public function testShorterTrustedLifetimeNeverShortensNativeLifetime(): void
    {
        $this->signedIn(7);
        $this->configure(true, 300);
        $this->deviceManager->method('isCurrentRequestTrusted')->willReturn(true);

        $this->assertSame(self::NATIVE, $this->lifetime->resolve(self::NATIVE));
    }

    public function testFeatureDisabledKeepsNativeLifetime(): void
    {
        $this->signedIn(7);
        $this->configure(false, 28800);
        $this->deviceManager->expects($this->never())->method('isCurrentRequestTrusted');

        $this->assertSame(self::NATIVE, $this->lifetime->resolve(self::NATIVE));
    }

    public function testNoSignedInAdminKeepsNativeLifetime(): void
    {
        $this->authSession->method('getUser')->willReturn(null);
        $this->configure(true, 28800);
        $this->deviceManager->expects($this->never())->method('isCurrentRequestTrusted');

        $this->assertSame(self::NATIVE, $this->lifetime->resolve(self::NATIVE));
    }

    public function testDeviceCheckErrorFailsClosed(): void
    {
        $this->signedIn(7);
        $this->configure(true, 28800);
        $this->deviceManager->method('isCurrentRequestTrusted')->willThrowException(new \RuntimeException('db down'));

        $this->assertSame(self::NATIVE, $this->lifetime->resolve(self::NATIVE));
    }

    private function signedIn(int $adminUserId): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $user->method('getId')->willReturn($adminUserId);
        $this->authSession->method('getUser')->willReturn($user);
    }

    private function configure(bool $enabled, int $lifetime): void
    {
        $this->configProvider->method('isTrustedDevicesEnabled')->willReturn($enabled);
        $this->configProvider->method('getTrustedDeviceSessionLifetime')->willReturn($lifetime);
    }
}

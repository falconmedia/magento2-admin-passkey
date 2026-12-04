<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Observer;

use FalconMedia\AdminPasskey\Model\Lockout\LockoutManagerInterface;
use FalconMedia\AdminPasskey\Model\Login\LoginAttemptRecorderInterface;
use FalconMedia\AdminPasskey\Model\TrustedDevice\TrustedDeviceManagerInterface;
use FalconMedia\AdminPasskey\Observer\HandleSuccessfulLogin;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\HTTP\Header as HttpHeader;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit coverage for recording password logins on the native login success event.
 */
class HandleSuccessfulLoginTest extends TestCase
{
    private LoginAttemptRecorderInterface&MockObject $recorder;

    protected function setUp(): void
    {
        $this->recorder = $this->createMock(LoginAttemptRecorderInterface::class);
    }

    public function testPasswordLoginIsRecorded(): void
    {
        $this->recorder->expects($this->once())->method('recordSuccess')
            ->with(7, LoginAttemptRecorderInterface::METHOD_PASSWORD, '10.0.0.1');

        $this->observer()->execute($this->event(['user' => $this->user()]));
    }

    public function testPasskeyLoginIsNotRecordedAsPassword(): void
    {
        $this->recorder->expects($this->never())->method('recordSuccess');

        $this->observer()->execute($this->event([
            'user' => $this->user(),
            LoginAttemptRecorderInterface::EVENT_METHOD_KEY => LoginAttemptRecorderInterface::METHOD_PASSKEY,
        ]));
    }

    private function observer(): HandleSuccessfulLogin
    {
        $remoteAddress = $this->createMock(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('10.0.0.1');

        return new HandleSuccessfulLogin(
            $this->createMock(LockoutManagerInterface::class),
            $this->createMock(TrustedDeviceManagerInterface::class),
            $remoteAddress,
            $this->createMock(HttpHeader::class),
            $this->createMock(LoggerInterface::class),
            $this->recorder
        );
    }

    private function user(): User
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(7);

        return $user;
    }

    private function event(array $data): Observer
    {
        return new Observer(['event' => new Event($data)]);
    }
}

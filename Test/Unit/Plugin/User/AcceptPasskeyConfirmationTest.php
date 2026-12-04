<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Plugin\User;

use FalconMedia\AdminPasskey\Api\AuditLoggerInterface;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Passkey\IdentityStepUp;
use FalconMedia\AdminPasskey\Plugin\User\AcceptPasskeyConfirmation;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit test for accepting a passkey confirmation token in performIdentityCheck().
 */
class AcceptPasskeyConfirmationTest extends TestCase
{
    private const TOKEN = 'apk-passkey-confirm:token';

    private IdentityStepUp&MockObject $stepUp;

    private ConfigProvider&MockObject $config;

    private AuditLoggerInterface&MockObject $auditLogger;

    /**
     * @var array<int,string>
     */
    private array $auditResults = [];

    private AcceptPasskeyConfirmation $plugin;

    protected function setUp(): void
    {
        $this->stepUp = $this->createMock(IdentityStepUp::class);
        $this->stepUp->method('isToken')->willReturnCallback(
            fn ($value) => is_string($value) && str_starts_with($value, 'apk-passkey-confirm:')
        );
        $this->config = $this->createMock(ConfigProvider::class);
        $this->config->method('isEnabled')->willReturn(true);
        $this->auditLogger = $this->createMock(AuditLoggerInterface::class);
        $this->auditLogger->method('record')->willReturnCallback(function (string $event, array $context) {
            $this->assertSame(AuditLoggerInterface::EVENT_IDENTITY_STEP_UP, $event);
            $this->auditResults[] = $context[AuditLoggerInterface::CONTEXT_METADATA]['result'];
        });

        $this->plugin = new AcceptPasskeyConfirmation(
            $this->stepUp,
            $this->config,
            $this->auditLogger,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testPasswordGoesToNativeCheck(): void
    {
        $user = $this->user();
        $this->stepUp->expects($this->never())->method('redeem');

        $result = $this->plugin->aroundPerformIdentityCheck($user, fn ($password) => 'native:' . $password, 'secret');

        $this->assertSame('native:secret', $result);
    }

    public function testValidTokenPassesWithoutCallingNativeCheck(): void
    {
        $user = $this->user();
        $this->stepUp->expects($this->once())->method('redeem')->with(7, self::TOKEN)->willReturn(true);

        $result = $this->plugin->aroundPerformIdentityCheck($user, $this->failingProceed(), self::TOKEN);

        $this->assertSame($user, $result);
        $this->assertSame(['success'], $this->auditResults);
    }

    public function testTokenOfAnotherAdminIsRejected(): void
    {
        // redeem() binds the token to the signed-in admin; a foreign token does not redeem.
        $this->stepUp->method('redeem')->willReturn(false);

        $this->expectException(AuthenticationException::class);
        try {
            $this->plugin->aroundPerformIdentityCheck($this->user(), $this->failingProceed(), self::TOKEN);
        } finally {
            $this->assertSame(['failure'], $this->auditResults);
        }
    }

    public function testTokenIsRejectedWhenModuleIsDisabled(): void
    {
        $config = $this->createMock(ConfigProvider::class);
        $config->method('isEnabled')->willReturn(false);
        $plugin = new AcceptPasskeyConfirmation(
            $this->stepUp,
            $config,
            $this->auditLogger,
            $this->createMock(LoggerInterface::class)
        );
        $this->stepUp->expects($this->never())->method('redeem');

        $this->expectException(AuthenticationException::class);
        $plugin->aroundPerformIdentityCheck($this->user(), $this->failingProceed(), self::TOKEN);
    }

    public function testLockedAdminIsRejected(): void
    {
        $this->stepUp->method('redeem')->willReturn(true);
        $user = $this->user(lockExpires: gmdate('Y-m-d H:i:s', time() + 600));

        $this->expectException(UserLockedException::class);
        $this->plugin->aroundPerformIdentityCheck($user, $this->failingProceed(), self::TOKEN);
    }

    public function testInactiveAdminIsRejected(): void
    {
        $this->stepUp->method('redeem')->willReturn(true);

        $this->expectException(AuthenticationException::class);
        $this->plugin->aroundPerformIdentityCheck($this->user(isActive: '0'), $this->failingProceed(), self::TOKEN);
    }

    public function testAdminWithoutRoleIsRejected(): void
    {
        $this->stepUp->method('redeem')->willReturn(true);

        $this->expectException(AuthenticationException::class);
        $this->plugin->aroundPerformIdentityCheck($this->user(hasRole: false), $this->failingProceed(), self::TOKEN);
    }

    /**
     * Admin user mock; reload() is stubbed so a reloaded clone keeps the same state.
     *
     * @param string|null $lockExpires
     * @param string $isActive
     * @param bool $hasRole
     * @return User&MockObject
     */
    private function user(?string $lockExpires = null, string $isActive = '1', bool $hasRole = true): User&MockObject
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'hasAssigned2Role', 'reload'])
            ->addMethods(['getLockExpires', 'getIsActive'])
            ->getMock();
        $user->method('getId')->willReturn(7);
        $user->method('getLockExpires')->willReturn($lockExpires);
        $user->method('getIsActive')->willReturn($isActive);
        $user->method('hasAssigned2Role')->willReturn($hasRole ? [['role_id' => 1]] : []);
        $user->method('reload')->willReturnSelf();

        return $user;
    }

    /**
     * A token must never reach the native password check.
     *
     * @return callable
     */
    private function failingProceed(): callable
    {
        return function () {
            $this->fail('A passkey confirmation token must not reach the native password check.');
        };
    }
}

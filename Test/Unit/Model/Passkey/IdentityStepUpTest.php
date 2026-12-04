<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\Passkey;

use FalconMedia\AdminPasskey\Model\Passkey\IdentityStepUp;
use Magento\Backend\Model\Auth\Session as AdminAuthSession;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for the single-use passkey confirmation token.
 */
class IdentityStepUpTest extends TestCase
{
    private const NOW = 1_700_000_000;

    /**
     * @var array<string,mixed>
     */
    private array $sessionData = [];

    private int $now = self::NOW;

    private int $sessionUserId = 7;

    private IdentityStepUp $stepUp;

    protected function setUp(): void
    {
        $session = $this->getMockBuilder(AdminAuthSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getData'])
            ->addMethods(['setData', 'getUser'])
            ->getMock();
        $session->method('setData')->willReturnCallback(function (string $key, $value) use ($session) {
            $this->sessionData[$key] = $value;
            return $session;
        });
        $session->method('getData')->willReturnCallback(function ($key = '', $clear = false) {
            $value = $this->sessionData[$key] ?? null;
            if ($clear) {
                unset($this->sessionData[$key]);
            }

            return $value;
        });
        $session->method('getUser')->willReturnCallback(function () {
            $user = $this->getMockBuilder(User::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getId'])
                ->getMock();
            $user->method('getId')->willReturn($this->sessionUserId);

            return $user;
        });

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturnCallback(fn () => $this->now);

        $this->stepUp = new IdentityStepUp($session, $dateTime);
    }

    public function testTokenIsAcceptedOnceForTheSameAdmin(): void
    {
        $token = $this->stepUp->issue(7);

        $this->assertTrue($this->stepUp->isToken($token));
        $this->assertTrue($this->stepUp->redeem(7, $token));
        $this->assertFalse($this->stepUp->redeem(7, $token), 'a token is single use');
    }

    public function testTokenIsRejectedForAnotherAdmin(): void
    {
        $token = $this->stepUp->issue(7);

        $this->assertFalse($this->stepUp->redeem(8, $token));
    }

    public function testTokenIsRejectedWhenSessionUserDiffers(): void
    {
        $token = $this->stepUp->issue(7);
        $this->sessionUserId = 9;

        $this->assertFalse($this->stepUp->redeem(7, $token));
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = $this->stepUp->issue(7);
        $this->now = self::NOW + 301;

        $this->assertFalse($this->stepUp->redeem(7, $token));
    }

    public function testWrongTokenIsRejectedAndConsumesTheGrant(): void
    {
        $token = $this->stepUp->issue(7);

        $this->assertFalse($this->stepUp->redeem(7, IdentityStepUp::TOKEN_PREFIX . 'guess'));
        $this->assertFalse($this->stepUp->redeem(7, $token), 'a failed attempt drops the grant');
    }

    public function testPlainPasswordIsNotAToken(): void
    {
        $this->assertFalse($this->stepUp->isToken('Secret123!'));
        $this->assertFalse($this->stepUp->isToken(null));
    }
}

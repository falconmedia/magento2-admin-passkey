<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\Auth;

use FalconMedia\AdminPasskey\Model\Auth\AdminSessionCreator;
use FalconMedia\AdminPasskey\Model\Auth\NativeLoginGuard;
use FalconMedia\AdminPasskey\Model\Auth\NativeLoginRecorder;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Config\Source\PasskeyTwoFaPolicy;
use FalconMedia\AdminPasskey\Model\Login\LoginAttemptRecorderInterface;
use FalconMedia\AdminPasskey\Test\Unit\Stub\AdminAuthSessionStub;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for passkey session creation, native auth checks and the passkey 2FA policy.
 */
class AdminSessionCreatorTest extends TestCase
{
    private AdminAuthSessionStub&MockObject $authSession;

    private UserFactory&MockObject $userFactory;

    private EventManagerInterface&MockObject $eventManager;

    private BackendUrlInterface&MockObject $backendUrl;

    private TfaInterface&MockObject $tfa;

    private TfaSessionInterface&MockObject $tfaSession;

    private NativeLoginGuard&MockObject $loginGuard;

    private NativeLoginRecorder&MockObject $loginRecorder;

    private ConfigProvider&MockObject $configProvider;

    private AdminSessionCreator $adminSessionCreator;

    protected function setUp(): void
    {
        $this->authSession = $this->getMockBuilder(AdminAuthSessionStub::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setUser', 'processLogin', 'processLogout'])
            ->getMock();
        $this->userFactory = $this->createMock(UserFactory::class);
        $this->eventManager = $this->createMock(EventManagerInterface::class);
        $this->backendUrl = $this->createMock(BackendUrlInterface::class);
        $this->tfa = $this->createMock(TfaInterface::class);
        $this->tfaSession = $this->createMock(TfaSessionInterface::class);
        $this->loginGuard = $this->createMock(NativeLoginGuard::class);
        $this->loginRecorder = $this->createMock(NativeLoginRecorder::class);
        $this->configProvider = $this->createMock(ConfigProvider::class);

        $this->adminSessionCreator = new AdminSessionCreator(
            $this->authSession,
            $this->userFactory,
            $this->eventManager,
            $this->backendUrl,
            $this->tfa,
            $this->tfaSession,
            $this->loginGuard,
            $this->loginRecorder,
            $this->configProvider
        );
    }

    /**
     * @return array<string,array{0:string,1:bool}>
     */
    public static function redirectProvider(): array
    {
        return [
            'admin page' => ['https://shop.example/admin/sales/order/', true],
            'admin root' => ['https://shop.example/admin/', true],
            'other host' => ['https://evil.example/admin/', false],
            'host prefix trick' => ['https://shop.example.evil.example/admin/', false],
            'userinfo trick' => ['https://shop.example@evil.example/admin/', false],
            'scheme downgrade' => ['http://shop.example/admin/', false],
            'other port' => ['https://shop.example:8443/admin/', false],
            'outside admin path' => ['https://shop.example/customer/account/', false],
            'backslash' => ['https://shop.example/admin/\\evil.example', false],
            'dot segments' => ['https://shop.example/admin/../customer/', false],
            'encoded dot segments' => ['https://shop.example/admin/%2e%2e/customer/', false],
            'mixed encoded dot segments' => ['https://shop.example/admin/%2E./customer/', false],
            'admin prefix lookalike' => ['https://shop.example/adminx/', false],
            'newline' => ["https://shop.example/admin/\nfoo", false],
            'relative' => ['/admin/', false],
            'javascript' => ['javascript:alert(1)', false],
        ];
    }

    /**
     * @dataProvider redirectProvider
     */
    #[DataProvider('redirectProvider')]
    public function testResolveRedirectUrlOnlyAllowsAdminUrls(string $url, bool $allowed): void
    {
        $this->backendUrl->method('getBaseUrl')->willReturn('https://shop.example/');
        $this->backendUrl->method('getAreaFrontName')->willReturn('admin');
        $this->backendUrl->method('getStartupPageUrl')->willReturn('admin/dashboard');
        $this->backendUrl->method('getUrl')->willReturn('https://shop.example/admin/dashboard/');

        $resolved = $this->adminSessionCreator->resolveRedirectUrl($url);

        $this->assertSame($allowed ? $url : 'https://shop.example/admin/dashboard/', $resolved);
    }

    public function testUserVerifiedLoginGrantsTfaAccessWhenTwoFactorAuthIsEnabled(): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIsActive', 'load'])
            ->getMock();
        $user->method('getId')->willReturn(42);
        $user->method('getIsActive')->willReturn(1);

        $this->userFactory->method('create')->willReturn($user);
        $user->expects($this->once())->method('load')->with(42)->willReturnSelf();

        $this->authSession->expects($this->once())->method('setUser')->with($user);
        $this->authSession->expects($this->once())->method('processLogin');

        $this->loginGuard->expects($this->once())->method('assertCanLogin')->with($user);
        $this->loginRecorder->expects($this->once())->method('afterLogin')->with($user);

        $this->tfa->expects($this->once())->method('isEnabled')->willReturn(true);
        $this->tfaSession->expects($this->once())->method('grantAccess');

        $this->eventManager->expects($this->once())->method('dispatch')
            ->with('backend_auth_user_login_success', [
                'user' => $user,
                LoginAttemptRecorderInterface::EVENT_METHOD_KEY => LoginAttemptRecorderInterface::METHOD_PASSKEY,
            ]);

        $this->adminSessionCreator->login(42, true);
    }

    public function testLoginWithoutUserVerificationKeepsMagentoTwoFactorAuthWhenPolicyRequiresIt(): void
    {
        $user = $this->activeUser(42);
        $this->configProvider->method('getPasskeyTwoFaPolicy')->willReturn(PasskeyTwoFaPolicy::USER_VERIFIED);
        $this->tfa->method('isEnabled')->willReturn(true);

        $this->authSession->expects($this->once())->method('processLogin');
        $this->tfaSession->expects($this->never())->method('grantAccess');
        $this->eventManager->expects($this->once())->method('dispatch')
            ->with('backend_auth_user_login_success', [
                'user' => $user,
                LoginAttemptRecorderInterface::EVENT_METHOD_KEY => LoginAttemptRecorderInterface::METHOD_PASSKEY,
            ]);

        $this->adminSessionCreator->login(42, false);
    }

    /**
     * @return array<string,array{0:string,1:bool,2:bool}>
     */
    public static function twoFaPolicyProvider(): array
    {
        return [
            'always, no UV' => [PasskeyTwoFaPolicy::ALWAYS, false, true],
            'always, UV' => [PasskeyTwoFaPolicy::ALWAYS, true, true],
            'unset falls back to always' => ['', false, true],
            'user verified, UV' => [PasskeyTwoFaPolicy::USER_VERIFIED, true, true],
            'user verified, no UV' => [PasskeyTwoFaPolicy::USER_VERIFIED, false, false],
            'never, UV' => [PasskeyTwoFaPolicy::NEVER, true, false],
        ];
    }

    /**
     * @dataProvider twoFaPolicyProvider
     */
    #[DataProvider('twoFaPolicyProvider')]
    public function testTwoFaPolicyDecidesWhetherPasskeyGrantsTfaAccess(
        string $policy,
        bool $userVerified,
        bool $granted
    ): void {
        $this->activeUser(42);
        $this->configProvider->method('getPasskeyTwoFaPolicy')->willReturn($policy);
        $this->tfa->method('isEnabled')->willReturn(true);

        $this->tfaSession->expects($granted ? $this->once() : $this->never())->method('grantAccess');

        $this->adminSessionCreator->login(42, $userVerified);
    }

    public function testGuardRejectionPreventsSession(): void
    {
        $this->activeUser(42);
        $this->loginGuard->method('assertCanLogin')
            ->willThrowException(new AuthenticationException(__('locked')));

        $this->authSession->expects($this->never())->method('setUser');
        $this->authSession->expects($this->never())->method('processLogin');
        $this->tfaSession->expects($this->never())->method('grantAccess');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->expectException(AuthenticationException::class);
        $this->adminSessionCreator->login(42, true);
    }

    public function testRecorderFailureLogsTheSessionOut(): void
    {
        $this->activeUser(42);
        $this->loginRecorder->method('afterLogin')->willThrowException(new \RuntimeException('db down'));

        $this->authSession->expects($this->once())->method('processLogin');
        $this->authSession->expects($this->once())->method('processLogout');
        $this->tfaSession->expects($this->never())->method('grantAccess');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->expectException(AuthenticationException::class);
        $this->adminSessionCreator->login(42, true);
    }

    /**
     * Wire the user factory to return an active user with the given id.
     *
     * @param int $id
     * @return User&MockObject
     */
    private function activeUser(int $id): User
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIsActive', 'load'])
            ->getMock();
        $user->method('getId')->willReturn($id);
        $user->method('getIsActive')->willReturn(1);
        $user->method('load')->willReturnSelf();
        $this->userFactory->method('create')->willReturn($user);

        return $user;
    }

    public function testLoginDoesNotGrantTfaAccessWhenTwoFactorAuthIsDisabled(): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIsActive', 'load'])
            ->getMock();
        $user->method('getId')->willReturn(7);
        $user->method('getIsActive')->willReturn(1);

        $this->userFactory->method('create')->willReturn($user);
        $user->expects($this->once())->method('load')->with(7)->willReturnSelf();

        $this->authSession->expects($this->once())->method('setUser')->with($user);
        $this->authSession->expects($this->once())->method('processLogin');

        $this->tfa->expects($this->once())->method('isEnabled')->willReturn(false);
        $this->tfaSession->expects($this->never())->method('grantAccess');

        $this->eventManager->expects($this->once())->method('dispatch')
            ->with('backend_auth_user_login_success', [
                'user' => $user,
                LoginAttemptRecorderInterface::EVENT_METHOD_KEY => LoginAttemptRecorderInterface::METHOD_PASSKEY,
            ]);

        $this->adminSessionCreator->login(7, true);
    }

    public function testLoginRejectsInactiveUser(): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIsActive', 'load'])
            ->getMock();
        $user->method('getId')->willReturn(null);
        $user->method('getIsActive')->willReturn(0);

        $this->userFactory->method('create')->willReturn($user);
        $user->expects($this->once())->method('load')->with(99)->willReturnSelf();

        $this->authSession->expects($this->never())->method('setUser');
        $this->loginGuard->expects($this->never())->method('assertCanLogin');
        $this->tfaSession->expects($this->never())->method('grantAccess');

        $this->expectException(AuthenticationException::class);

        $this->adminSessionCreator->login(99, true);
    }
}

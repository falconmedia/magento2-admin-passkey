<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Plugin\Backend\Authentication;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Plugin\Backend\Authentication\AllowPasskeyLoginActions;
use Magento\Backend\App\AbstractAction;
use Magento\Backend\App\Action\Plugin\Authentication;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the pre-auth open-action whitelist decision logic.
 */
class AllowPasskeyLoginActionsTest extends TestCase
{
    private const OPEN_ACTIONS = ['adminpasskey_login_options', 'adminpasskey_login_verify'];

    private AllowPasskeyLoginActions $plugin;

    protected function setUp(): void
    {
        $this->plugin = new AllowPasskeyLoginActions(
            $this->createMock(ConfigProvider::class),
            self::OPEN_ACTIONS
        );
    }

    /**
     * @dataProvider whitelistedActionProvider
     */
    #[DataProvider('whitelistedActionProvider')]
    public function testWhitelistedActionsAreOpen(string $fullActionName): void
    {
        $request = $this->createHttpRequest($fullActionName);

        $this->assertTrue($this->plugin->isOpenAction($request));
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function whitelistedActionProvider(): array
    {
        return [
            'options endpoint' => ['adminpasskey_login_options'],
            'verify endpoint' => ['adminpasskey_login_verify'],
            'case insensitive' => ['ADMINPASSKEY_LOGIN_OPTIONS'],
        ];
    }

    /**
     * @dataProvider nonWhitelistedActionProvider
     */
    #[DataProvider('nonWhitelistedActionProvider')]
    public function testNonWhitelistedActionsStayGated(string $fullActionName): void
    {
        $request = $this->createHttpRequest($fullActionName);

        $this->assertFalse($this->plugin->isOpenAction($request));
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function nonWhitelistedActionProvider(): array
    {
        return [
            'registration options must stay behind ACL' => ['adminpasskey_register_options'],
            'registration verify must stay behind ACL' => ['adminpasskey_register_verify'],
            'audit grid must stay behind ACL' => ['adminpasskey_audit_index'],
            'unrelated admin action' => ['adminhtml_dashboard_index'],
        ];
    }

    public function testOpenActionBypassesLoginRedirectWhenModuleEnabled(): void
    {
        $plugin = $this->pluginWithEnabled(true);
        $request = $this->createHttpRequest('adminpasskey_login_options');
        $nativeCalled = false;

        $result = $plugin->aroundAroundDispatch(
            $this->createMock(Authentication::class),
            function () use (&$nativeCalled) {
                $nativeCalled = true;
                return 'native';
            },
            $this->createMock(AbstractAction::class),
            fn () => 'controller',
            $request
        );

        $this->assertSame('controller', $result);
        $this->assertFalse($nativeCalled);
    }

    public function testOpenActionKeepsNativeAuthWhenModuleDisabled(): void
    {
        $plugin = $this->pluginWithEnabled(false);
        $request = $this->createHttpRequest('adminpasskey_login_verify');

        $result = $plugin->aroundAroundDispatch(
            $this->createMock(Authentication::class),
            fn () => 'native',
            $this->createMock(AbstractAction::class),
            fn () => 'controller',
            $request
        );

        $this->assertSame('native', $result);
    }

    private function pluginWithEnabled(bool $enabled): AllowPasskeyLoginActions
    {
        $config = $this->createMock(ConfigProvider::class);
        $config->method('isEnabled')->willReturn($enabled);

        return new AllowPasskeyLoginActions($config, self::OPEN_ACTIONS);
    }

    public function testNonHttpRequestIsNeverOpen(): void
    {
        /** @var RequestInterface&MockObject $request */
        $request = $this->createMock(RequestInterface::class);

        $this->assertFalse($this->plugin->isOpenAction($request));
    }

    /**
     * Build an HTTP request stub returning the given full action name.
     *
     * @param string $fullActionName
     * @return HttpRequest&MockObject
     */
    private function createHttpRequest(string $fullActionName): HttpRequest
    {
        /** @var HttpRequest&MockObject $request */
        $request = $this->createMock(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($fullActionName);

        return $request;
    }
}

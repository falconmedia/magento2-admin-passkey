<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\Config\Backend;

use FalconMedia\AdminPasskey\Model\Config\Backend\PasswordFallback;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the SendCloud guard on "Enable Password Fallback".
 */
class PasswordFallbackTest extends TestCase
{
    public function testDisablingIsRefusedWhileSendCloudIsInstalled(): void
    {
        $this->expectException(LocalizedException::class);
        $this->backend(true, '0')->beforeSave();
    }

    public function testEnablingIsAllowedWhileSendCloudIsInstalled(): void
    {
        $this->backend(true, '1')->beforeSave();
        $this->addToAssertionCount(1);
    }

    public function testDisablingIsAllowedWithoutSendCloud(): void
    {
        $this->backend(false, '0')->beforeSave();
        $this->addToAssertionCount(1);
    }

    private function backend(bool $sendcloudEnabled, string $value): PasswordFallback
    {
        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isEnabled')
            ->with(PasswordFallback::SENDCLOUD_MODULE)
            ->willReturn($sendcloudEnabled);

        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(EventManagerInterface::class));

        $backend = new PasswordFallback(
            $context,
            $this->createMock(Registry::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(TypeListInterface::class),
            $moduleManager,
            $this->createMock(AbstractResource::class)
        );
        $backend->setValue($value);

        return $backend;
    }
}

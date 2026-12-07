<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Stub;

use Magento\Backend\Model\Auth\Session;

/**
 * Admin session with its magic accessors declared, so PHPUnit can mock them.
 *
 * MockBuilder::addMethods() was removed in PHPUnit 12 (Magento 2.4.9).
 */
class AdminAuthSessionStub extends Session
{
    /**
     * @return \Magento\User\Model\User|null
     */
    public function getUser()
    {
        return $this->__call('getUser', []);
    }

    /**
     * @param \Magento\User\Model\User|null $user
     * @return $this
     */
    public function setUser($user)
    {
        return $this->__call('setUser', [$user]);
    }

    /**
     * @param string $key
     * @param mixed $value
     * @return $this
     */
    public function setData($key, $value = null)
    {
        return $this->__call('setData', [$key, $value]);
    }
}

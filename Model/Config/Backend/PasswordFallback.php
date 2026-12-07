<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Registry;

/**
 * Backend model for "Enable Password Fallback".
 *
 * Refuses to disable the fallback while SendCloud is installed: SendCloud signs in
 * through the admin token endpoint with a username and password, which the
 * disabled fallback rejects.
 */
class PasswordFallback extends Value
{
    public const SENDCLOUD_MODULE = 'SendCloud_SendCloud';

    /**
     * @param array<string, mixed> $data
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly ModuleManager $moduleManager,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Block "No" while SendCloud depends on password-based admin tokens.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        if (!(bool) $this->getValue() && $this->moduleManager->isEnabled(self::SENDCLOUD_MODULE)) {
            throw new LocalizedException(__(
                'Password fallback cannot be disabled while SendCloud is installed: SendCloud signs in with an Admin username and password.'
            ));
        }

        return parent::beforeSave();
    }
}

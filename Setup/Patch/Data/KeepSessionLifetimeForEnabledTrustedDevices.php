<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Upgrade path for the trusted-device session lifetime (1.2.0).
 *
 * Before 1.2.0 a trusted device had no effect on the Admin session. Installations
 * that already saved "Enable Trusted Devices = Yes" would otherwise get the new
 * default of one week on upgrade without anyone opting in. For every scope where
 * trusted devices are explicitly enabled and no session lifetime is stored yet,
 * this patch stores 0 (= use Magento's Admin Session Lifetime), so the session
 * behaviour stays the same until an admin chooses a longer lifetime.
 *
 * Fresh installations have no stored rows and use the defaults from config.xml.
 */
class KeepSessionLifetimeForEnabledTrustedDevices implements DataPatchInterface
{
    private const PATH_ENABLED = 'adminpasskey/trusted_devices/enabled';

    private const PATH_SESSION_LIFETIME = 'adminpasskey/trusted_devices/session_lifetime_minutes';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $enabledScopes = $connection->fetchAll(
            $connection->select()
                ->from($table, ['scope', 'scope_id'])
                ->where('path = ?', self::PATH_ENABLED)
                ->where('value = ?', '1')
        );

        foreach ($enabledScopes as $row) {
            $exists = $connection->fetchOne(
                $connection->select()
                    ->from($table, ['config_id'])
                    ->where('path = ?', self::PATH_SESSION_LIFETIME)
                    ->where('scope = ?', $row['scope'])
                    ->where('scope_id = ?', (int) $row['scope_id'])
            );
            if ($exists !== false) {
                continue;
            }

            $connection->insert($table, [
                'scope' => $row['scope'],
                'scope_id' => (int) $row['scope_id'],
                'path' => self::PATH_SESSION_LIFETIME,
                'value' => '0',
            ]);
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}

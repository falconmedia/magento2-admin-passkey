<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Setup\Patch\Data;

use FalconMedia\AdminPasskey\Model\Fail2Ban\Fail2BanLogger;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Upgrade path for the restricted Fail2Ban log path (1.2.0).
 *
 * Older versions accepted any path below the Magento root. Stored values that are
 * not a *.log file below var/log/ are reset to the safe default, so existing
 * installations keep logging without manual work after setup:upgrade.
 */
class ResetUnsafeFail2BanLogPath implements DataPatchInterface
{
    private const CONFIG_PATH = 'adminpasskey/fail2ban/log_path';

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

        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($table, ['config_id', 'value'])
                ->where('path = ?', self::CONFIG_PATH)
        );

        foreach ($rows as $configId => $value) {
            $relative = ltrim(trim((string) $value), '/');
            if ($relative !== ''
                && !str_contains($relative, '..')
                && preg_match(Fail2BanLogger::ALLOWED_PATH_PATTERN, $relative) === 1
            ) {
                continue;
            }

            $connection->update(
                $table,
                ['value' => Fail2BanLogger::DEFAULT_LOG_PATH],
                ['config_id = ?' => (int) $configId]
            );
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

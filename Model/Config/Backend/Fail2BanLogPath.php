<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\Config\Backend;

use FalconMedia\AdminPasskey\Model\Fail2Ban\Fail2BanLogger;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Backend model for the Fail2Ban log path.
 *
 * Only a *.log file below var/log/ is accepted, so the setting can never point the
 * log writer at a web-reachable or executable file (for example pub/x.php).
 * {@see Fail2BanLogger} enforces the same rule at write time.
 */
class Fail2BanLogPath extends Value
{
    /**
     * Validate the configured path before it is saved.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $path = ltrim(trim((string) $this->getValue()), '/');

        if ($path !== ''
            && (str_contains($path, '..') || preg_match(Fail2BanLogger::ALLOWED_PATH_PATTERN, $path) !== 1)
        ) {
            throw new LocalizedException(
                __('The Fail2Ban log path must be a .log file below var/log/, for example var/log/adminpasskey_fail2ban.log.')
            );
        }

        $this->setValue($path);

        return parent::beforeSave();
    }
}

<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * When a successful passkey login satisfies Magento 2FA.
 */
class PasskeyTwoFaPolicy implements OptionSourceInterface
{
    public const ALWAYS = 'always';
    public const USER_VERIFIED = 'user_verified';
    public const NEVER = 'never';

    /**
     * @inheritdoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::ALWAYS, 'label' => __('Always')],
            ['value' => self::USER_VERIFIED, 'label' => __('Only with PIN or Biometrics')],
            ['value' => self::NEVER, 'label' => __('Never')],
        ];
    }
}

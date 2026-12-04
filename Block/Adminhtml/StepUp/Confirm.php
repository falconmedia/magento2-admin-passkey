<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Block\Adminhtml\StepUp;

use FalconMedia\AdminPasskey\Api\CredentialRepositoryInterface;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Wires "confirm with passkey" onto Admin forms that ask for "Your Password".
 *
 * Rendered on every Admin page but only outputs the JS component when the module
 * is enabled and the signed-in admin has at least one active passkey. The JS
 * only acts on pages that contain a current-password field.
 */
class Confirm extends Template
{
    public function __construct(
        Context $context,
        private readonly ConfigProvider $configProvider,
        private readonly AdminSession $adminSession,
        private readonly CredentialRepositoryInterface $credentialRepository,
        private readonly Json $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Whether the component should be rendered for the current admin.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        try {
            if (!$this->configProvider->isEnabled()) {
                return false;
            }
            $user = $this->adminSession->getUser();
            $adminUserId = $user !== null ? (int) $user->getId() : 0;

            return $adminUserId > 0
                && $this->credentialRepository->listActiveForAdmin($adminUserId)->getTotalCount() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * JSON config for the JS component.
     *
     * @return string
     */
    public function getComponentConfigJson(): string
    {
        return (string) $this->json->serialize([
            'optionsUrl' => $this->getUrl('adminpasskey/stepup/options'),
            'verifyUrl' => $this->getUrl('adminpasskey/stepup/verify'),
            'fieldSelector' => 'input[name="current_password"], input[name="password_confirm_current"]',
            'labels' => [
                'hint' => (string) __('You will confirm with your passkey when you save.'),
                'usePassword' => (string) __('Use my password instead'),
                'failed' => (string) __('Your passkey could not be confirmed. Please enter your password.'),
            ],
        ]);
    }
}

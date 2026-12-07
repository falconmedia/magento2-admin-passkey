<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Controller\Adminhtml\StepUp;

use FalconMedia\AdminPasskey\Controller\Adminhtml\AbstractPasskeyJsonAction;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Endpoint\JsonPayloadFactory;
use FalconMedia\AdminPasskey\Model\Login\RateLimiterInterface;
use FalconMedia\AdminPasskey\Model\WebAuthn\AssertionChallengeServiceInterface;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Psr\Log\LoggerInterface;

/**
 * Assertion options for confirming the signed-in admin's identity with a passkey.
 *
 * The challenge is bound to the signed-in admin, only that admin's credentials
 * are allowed and user verification (PIN/biometrics) is always required.
 *
 * @internal Admin-only support; not part of a public web API contract.
 */
class Options extends AbstractPasskeyJsonAction implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'FalconMedia_AdminPasskey::passkeys';

    private const RATE_LIMIT_PREFIX = 'stepup_options_';

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        FormKeyValidator $formKeyValidator,
        RemoteAddress $remoteAddress,
        JsonPayloadFactory $jsonPayload,
        LoggerInterface $appLogger,
        private readonly AssertionChallengeServiceInterface $assertionChallengeService,
        private readonly RateLimiterInterface $rateLimiter,
        private readonly ConfigProvider $configProvider
    ) {
        parent::__construct($context, $resultJsonFactory, $formKeyValidator, $remoteAddress, $jsonPayload, $appLogger);
    }

    /**
     * Every signed-in admin may confirm their own identity.
     *
     * @return bool
     */
    protected function _isAllowed(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    protected function handle(): array
    {
        if (!$this->configProvider->isEnabled()) {
            return $this->jsonPayload->error((string) __('Passkeys are disabled.'));
        }

        $adminUserId = (int) $this->_auth->getUser()->getId();
        $bucket = self::RATE_LIMIT_PREFIX . $adminUserId;
        if ($this->rateLimiter->isLimited($bucket)) {
            return $this->jsonPayload->error((string) __('Too many attempts. Please wait and try again.'));
        }
        $this->rateLimiter->registerAttempt($bucket);

        $options = $this->assertionChallengeService->createOptions($adminUserId, $this->getRemoteIp());
        if (($options['allowCredentials'] ?? []) === []) {
            return $this->jsonPayload->error((string) __('You have no active passkey.'));
        }
        $options['userVerification'] = 'required';

        return $this->jsonPayload->success(['publicKey' => $options]);
    }
}

<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Controller\Adminhtml\StepUp;

use FalconMedia\AdminPasskey\Api\AuditLoggerInterface;
use FalconMedia\AdminPasskey\Controller\Adminhtml\AbstractPasskeyJsonAction;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Endpoint\JsonPayloadFactory;
use FalconMedia\AdminPasskey\Model\Lockout\LockoutManagerInterface;
use FalconMedia\AdminPasskey\Model\Login\RateLimiterInterface;
use FalconMedia\AdminPasskey\Model\Passkey\IdentityStepUp;
use FalconMedia\AdminPasskey\Model\WebAuthn\AssertionVerificationServiceInterface;
use FalconMedia\AdminPasskey\Model\WebAuthn\Exception\WebAuthnVerificationException;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Verify a passkey assertion of the signed-in admin and issue a one-time
 * confirmation token for the "Your Password" field.
 *
 * The assertion must belong to the signed-in admin and must carry user
 * verification. The token is single-use and valid for a few minutes.
 *
 * @internal Admin-only support; not part of a public web API contract.
 */
class Verify extends AbstractPasskeyJsonAction implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'FalconMedia_AdminPasskey::passkeys';

    private const RATE_LIMIT_PREFIX = 'stepup_verify_';

    private const PARAM_ASSERTION = 'assertion';

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        FormKeyValidator $formKeyValidator,
        RemoteAddress $remoteAddress,
        JsonPayloadFactory $jsonPayload,
        LoggerInterface $appLogger,
        private readonly AssertionVerificationServiceInterface $assertionVerificationService,
        private readonly IdentityStepUp $identityStepUp,
        private readonly RateLimiterInterface $rateLimiter,
        private readonly LockoutManagerInterface $lockoutManager,
        private readonly ConfigProvider $configProvider,
        private readonly Json $json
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
        if ($this->rateLimiter->isLimited($bucket) || $this->lockoutManager->isLocked($adminUserId, null, null)) {
            return $this->failure();
        }
        $this->rateLimiter->registerAttempt($bucket);

        $assertion = $this->readAssertion();
        if ($assertion === null) {
            return $this->failure();
        }

        try {
            $result = $this->assertionVerificationService->verify(
                $assertion,
                $this->getRemoteIp(),
                AuditLoggerInterface::EVENT_IDENTITY_STEP_UP
            );
        } catch (WebAuthnVerificationException) {
            return $this->failure();
        }

        if ($result->getAdminUserId() !== $adminUserId || !$result->isUserVerified()) {
            return $this->failure();
        }

        $this->rateLimiter->reset($bucket);

        return $this->jsonPayload->success(['token' => $this->identityStepUp->issue($adminUserId)]);
    }

    /**
     * Decode the posted assertion JSON, or null when malformed.
     *
     * @return array<string,mixed>|null
     */
    private function readAssertion(): ?array
    {
        $raw = $this->getRequest()->getParam(self::PARAM_ASSERTION);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $decoded = $this->json->unserialize($raw);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Generic failure envelope.
     *
     * @return array<string,mixed>
     */
    private function failure(): array
    {
        return $this->jsonPayload->error((string) __('Your passkey could not be confirmed. Please try again or use your password.'));
    }
}

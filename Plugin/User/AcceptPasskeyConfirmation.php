<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\User;

use FalconMedia\AdminPasskey\Api\AuditLoggerInterface;
use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Passkey\IdentityStepUp;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;

/**
 * Accept a passkey confirmation token where Magento asks for "Your Password".
 *
 * Core re-authentication (My Account, user save/delete, role save, integration
 * save, the module's own passkey registration) runs through
 * {@see User::performIdentityCheck()}. Only there, a value carrying the step-up
 * prefix is treated as a single-use token issued to the same signed-in admin after
 * a user-verified passkey assertion; it is never compared with the password hash.
 *
 * The token deliberately never reaches the admin_user_authenticate_after event:
 * core's AuthObserver would otherwise re-hash and store it as the admin's new
 * password when the stored hash uses an older algorithm. Login
 * ({@see User::authenticate()}) is not touched, so a token never works as a
 * password there.
 */
class AcceptPasskeyConfirmation
{
    public function __construct(
        private readonly IdentityStepUp $identityStepUp,
        private readonly ConfigProvider $configProvider,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Check a passkey confirmation token instead of the password.
     *
     * @param User $subject
     * @param callable $proceed
     * @param mixed $passwordString
     * @return User
     * @throws AuthenticationException
     * @throws UserLockedException
     */
    public function aroundPerformIdentityCheck(User $subject, callable $proceed, $passwordString)
    {
        if (!$this->identityStepUp->isToken($passwordString)) {
            return $proceed($passwordString);
        }

        $adminUserId = (int) $subject->getId();
        $redeemed = $this->configProvider->isEnabled()
            && $this->identityStepUp->redeem($adminUserId, (string) $passwordString);

        // Native performIdentityCheck() re-reads the user before the lock check; the
        // session user object can be stale (locked or deactivated since login).
        $current = $this->loadCurrentState($subject);

        // Same lock check as native performIdentityCheck().
        $lockExpires = $current->getLockExpires();
        if ($lockExpires && strtotime((string) $lockExpires . ' UTC') > time()) {
            throw new UserLockedException(__('Your account is temporarily disabled. Please try again later.'));
        }

        if (!$redeemed) {
            $this->audit($adminUserId, 'failure');
            throw new AuthenticationException(
                __('The password entered for the current user is invalid. Verify the password and try again.')
            );
        }

        // Same account checks as native verifyIdentity().
        if ((string) $current->getIsActive() !== '1') {
            throw new AuthenticationException(
                __(
                    'The account sign-in was incorrect or your account is disabled temporarily. '
                    . 'Please wait and try again later.'
                )
            );
        }
        if (!$subject->hasAssigned2Role($subject->getId())) {
            throw new AuthenticationException(__('More permissions are needed to access this.'));
        }

        $this->audit($adminUserId, 'success');

        return $subject;
    }

    /**
     * Fresh copy of the user from the database (lock and active state).
     *
     * @param User $subject
     * @return User
     */
    private function loadCurrentState(User $subject): User
    {
        $current = clone $subject;
        $current->reload();

        return $current;
    }

    /**
     * Record the use of a confirmation token; never break the flow.
     *
     * @param int $adminUserId
     * @param string $result
     * @return void
     */
    private function audit(int $adminUserId, string $result): void
    {
        try {
            $this->auditLogger->record(AuditLoggerInterface::EVENT_IDENTITY_STEP_UP, [
                AuditLoggerInterface::CONTEXT_TARGET => $adminUserId,
                AuditLoggerInterface::CONTEXT_METADATA => ['stage' => 'redeem', 'result' => $result],
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to record passkey confirmation audit event: ' . $e->getMessage());
        }
    }
}

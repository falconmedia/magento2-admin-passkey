<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Plugin\User;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Passkey\IdentityStepUp;
use Magento\Framework\Exception\AuthenticationException;
use Magento\User\Model\User;

/**
 * Accept a passkey confirmation token where Magento asks for "Your Password".
 *
 * Core re-authentication (My Account, user and role edits, integrations, the
 * module's own passkey registration) runs through
 * {@see User::performIdentityCheck()}, which calls {@see User::verifyIdentity()}.
 * A value carrying the step-up prefix is never compared with the password hash:
 * it is only valid as a fresh, single-use token issued to the same signed-in admin
 * after a user-verified passkey assertion. Events, failure counting and lock
 * checks of performIdentityCheck() stay native.
 */
class AcceptPasskeyConfirmation
{
    public function __construct(
        private readonly IdentityStepUp $identityStepUp,
        private readonly ConfigProvider $configProvider
    ) {
    }

    /**
     * Verify a passkey confirmation token instead of the password hash.
     *
     * @param User $subject
     * @param callable $proceed
     * @param mixed $password
     * @return bool
     * @throws AuthenticationException
     */
    public function aroundVerifyIdentity(User $subject, callable $proceed, $password)
    {
        if (!$this->identityStepUp->isToken($password)) {
            return $proceed($password);
        }

        if (!$this->configProvider->isEnabled()
            || !$this->identityStepUp->redeem((int) $subject->getId(), (string) $password)
        ) {
            return false;
        }

        // Same account checks as the native verifyIdentity().
        if ((string) $subject->getIsActive() !== '1') {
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

        return true;
    }
}

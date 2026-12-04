<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\Passkey;

use Magento\Backend\Model\Auth\Session as AdminAuthSession;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Passkey confirmation in place of the "Your Password" check in the Admin.
 *
 * After a user-verified passkey assertion for the signed-in admin, a random
 * one-time token is issued and its hash stored in the Admin session. The browser
 * puts the token in the current-password field; {@see self::redeem()} accepts it
 * exactly once, only for the same signed-in admin and only within the lifetime.
 *
 * @internal Admin-only support; not part of a public web API contract.
 */
class IdentityStepUp
{
    /**
     * Prefix that marks a step-up token in a password field.
     */
    public const TOKEN_PREFIX = 'apk-passkey-confirm:';

    /**
     * Session key holding the pending grant.
     */
    private const SESSION_KEY = 'adminpasskey_identity_step_up';

    /**
     * Maximum age of a grant in seconds.
     */
    private const GRANT_LIFETIME_SECONDS = 300;

    public function __construct(
        private readonly AdminAuthSession $authSession,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Whether a password-field value is a step-up token (not a real password).
     *
     * @param mixed $value
     * @return bool
     */
    public function isToken($value): bool
    {
        return is_string($value) && str_starts_with($value, self::TOKEN_PREFIX);
    }

    /**
     * Issue a one-time token for the admin; replaces any earlier grant.
     *
     * @param int $adminUserId
     * @return string
     */
    public function issue(int $adminUserId): string
    {
        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $this->authSession->setData(self::SESSION_KEY, [
            'admin_user_id' => $adminUserId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => $this->dateTime->gmtTimestamp() + self::GRANT_LIFETIME_SECONDS,
        ]);

        return $token;
    }

    /**
     * Accept the token once for the signed-in admin. Any attempt consumes the grant.
     *
     * @param int $adminUserId Admin whose identity is being checked.
     * @param string $token
     * @return bool
     */
    public function redeem(int $adminUserId, string $token): bool
    {
        $grant = $this->authSession->getData(self::SESSION_KEY);
        // Single use: drop the grant whatever the outcome.
        $this->authSession->setData(self::SESSION_KEY, null);

        if (!is_array($grant) || $adminUserId <= 0 || !$this->isToken($token)) {
            return false;
        }

        $sessionUser = $this->authSession->getUser();
        $sessionUserId = $sessionUser !== null ? (int) $sessionUser->getId() : 0;

        return $sessionUserId === $adminUserId
            && (int) ($grant['admin_user_id'] ?? 0) === $adminUserId
            && (int) ($grant['expires_at'] ?? 0) >= $this->dateTime->gmtTimestamp()
            && is_string($grant['token_hash'] ?? null)
            && hash_equals($grant['token_hash'], hash('sha256', $token));
    }
}

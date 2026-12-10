<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\Auth;

use FalconMedia\AdminPasskey\Model\Config\ConfigProvider;
use FalconMedia\AdminPasskey\Model\Config\Source\PasskeyTwoFaPolicy;
use FalconMedia\AdminPasskey\Model\Login\LoginAttemptRecorderInterface;
use Magento\Backend\Model\Auth\Session as AdminAuthSession;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\User\Model\UserFactory;

/**
 * Native-backed Admin session creator for the verified passkey login flow.
 *
 * The passkey path cannot call {@see \Magento\Backend\Model\Auth::login()} (there
 * is no password), so it reproduces what that call and its observers/plugins do:
 *
 *  - {@see NativeLoginGuard::assertCanLogin()} runs the account checks Magento
 *    applies to a password login (active, role assigned, native lock_expires,
 *    Magento_Security user expiration, module lockout for the account);
 *  - {@see AdminAuthSession::processLogin()} regenerates the session id,
 *    reloads the ACL and renews secret URLs;
 *  - {@see NativeLoginRecorder::afterLogin()} records the login (logdate/lognum),
 *    flags an expired password and registers the Magento_Security admin session
 *    (admin_user_session) including "terminate other sessions".
 *
 * Whether a passkey replaces Magento 2FA ({@see TfaSessionInterface::grantAccess()})
 * follows the "Skip Magento 2FA after Passkey Login" policy: always, only when the
 * authenticator performed user verification (PIN/biometrics), or never. When it
 * does not, the native 2FA challenge follows on the next request.
 *
 * @internal Admin-only support; not part of a public web API contract.
 */
class AdminSessionCreator implements AdminSessionCreatorInterface
{
    public function __construct(
        private readonly AdminAuthSession $authSession,
        private readonly UserFactory $userFactory,
        private readonly EventManagerInterface $eventManager,
        private readonly BackendUrlInterface $backendUrl,
        private readonly TfaInterface $tfa,
        private readonly TfaSessionInterface $tfaSession,
        private readonly NativeLoginGuard $loginGuard,
        private readonly NativeLoginRecorder $loginRecorder,
        private readonly ConfigProvider $configProvider
    ) {
    }

    /**
     * @inheritdoc
     */
    public function login(int $adminUserId, bool $userVerified = false): void
    {
        $user = $this->userFactory->create();
        $user->load($adminUserId);

        if (!$user->getId() || (int) $user->getIsActive() !== 1) {
            throw new AuthenticationException(
                __('The account sign-in was incorrect or your account is disabled temporarily.')
            );
        }

        $this->loginGuard->assertCanLogin($user);

        $this->authSession->setUser($user);
        // Native processLogin() regenerates the session id and reloads the ACL.
        $this->authSession->processLogin();

        try {
            $this->loginRecorder->afterLogin($user);
        } catch (\Throwable $e) {
            // Never leave a half-registered session behind (e.g. no admin_user_session row).
            $this->authSession->processLogout();
            throw new AuthenticationException(
                __('The account sign-in was incorrect or your account is disabled temporarily.'),
                $e instanceof \Exception ? $e : null
            );
        }

        if ($this->tfa->isEnabled() && $this->passkeySatisfiesTwoFa($userVerified)) {
            $this->tfaSession->grantAccess();
        }

        $this->eventManager->dispatch('backend_auth_user_login_success', [
            'user' => $user,
            LoginAttemptRecorderInterface::EVENT_METHOD_KEY => LoginAttemptRecorderInterface::METHOD_PASSKEY,
        ]);
    }

    /**
     * Whether this passkey login replaces Magento 2FA for the current session.
     *
     * @param bool $userVerified
     * @return bool
     */
    private function passkeySatisfiesTwoFa(bool $userVerified): bool
    {
        return match ($this->configProvider->getPasskeyTwoFaPolicy()) {
            PasskeyTwoFaPolicy::NEVER => false,
            PasskeyTwoFaPolicy::USER_VERIFIED => $userVerified,
            default => true,
        };
    }

    /**
     * @inheritdoc
     */
    public function resolveRedirectUrl(?string $requestedUrl = null): string
    {
        if ($requestedUrl !== null && $requestedUrl !== '' && $this->isSafeAdminUrl($requestedUrl)) {
            return $requestedUrl;
        }

        return $this->backendUrl->getUrl($this->backendUrl->getStartupPageUrl());
    }

    /**
     * Only allow redirecting to an absolute URL under the Admin base URL.
     *
     * @param string $url
     * @return bool
     */
    private function isSafeAdminUrl(string $url): bool
    {
        $baseUrl = $this->backendUrl->getBaseUrl();
        if ($baseUrl === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return false;
        }

        $target = parse_url($url);
        $base = parse_url($baseUrl);
        if (!is_array($target) || !is_array($base)
            || isset($target['user']) || isset($target['pass'])
            || !isset($target['scheme'], $target['host'], $base['scheme'], $base['host'])
        ) {
            return false;
        }

        // getBaseUrl() is the store link URL without the Admin front name, so the
        // allowed prefix is "<base path>/<admin front name>/".
        $frontName = trim((string) $this->backendUrl->getAreaFrontName(), '/');
        $basePath = rtrim($base['path'] ?? '', '/') . '/' . ($frontName !== '' ? $frontName . '/' : '');
        $targetPath = $target['path'] ?? '/';
        // Browsers treat %2e as "." in paths, so check the decoded path for dot segments too.
        if (preg_match('#(^|/)\.{1,2}(/|$)#', $targetPath) === 1
            || preg_match('#(^|/)\.{1,2}(/|$)#', rawurldecode($targetPath)) === 1
        ) {
            return false;
        }

        return strtolower($target['scheme']) === strtolower($base['scheme'])
            && strtolower($target['host']) === strtolower($base['host'])
            && ($target['port'] ?? null) === ($base['port'] ?? null)
            && str_starts_with($targetPath, $basePath)
            && !str_starts_with($targetPath, '//');
    }
}

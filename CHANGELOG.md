# Changelog

All notable changes to `falconmedia/magento2-admin-passkey` are documented in this file.

Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [1.2.2] - 2026-12-22

### Changed

- The default login layout is now Split Console instead of Spotlight. A layout saved in the configuration is kept.

### Fixed

- Passkey registration failed in a multi-website install whose default store view runs on another domain than the Admin: the relying party id was taken from the default store view. It now comes from the Admin base URL (or the custom Admin URL).
- A failed password login (wrong password, lockout) on the custom login designs showed no message and only reloaded the page. The message now shows in the login card and the password tab opens.
- The "Forgot?" link on the custom login designs was a dead `#` link. It now opens the Admin password reset page.
- A failed passkey registration now shows the browser error name next to the generic message.

## [1.2.1] - 2026-12-10

### Added

- **Skip Magento 2FA after Passkey Login** setting (Authentication Policy) with the options Always, Only with PIN or Biometrics, and Never. The default is Always, so a passkey login no longer asks for the Magento 2FA code.

### Fixed

- A passkey login with a password manager passkey (for example Dashlane) that does not report user verification was followed by the Magento 2FA code. With the default policy it now skips 2FA like any other passkey.

## [1.2.0] - 2026-12-07

### Security

- **Fail2Ban log path restricted to `var/log/*.log`.** Before, the path could point anywhere below the Magento root (for example `pub/x.php`) while the submitted username was written almost verbatim, so an admin with only configuration rights could plant PHP code via a failed login. The path is now validated on save and at write time, and the username in the log line is reduced to a safe character set so it can no longer inject an extra `ip=` field for fail2ban.
- WebAuthn ceremonies with `crossOrigin: true` or a `topOrigin` are rejected.
- Credential ids are canonicalised (unpadded base64url) and limited to 384 bytes on registration and login, so equivalent encodings cannot bypass the unique constraint or overflow the column.
- Registration challenges must be bound to the registering admin; an unbound challenge is refused.
- Authenticator data with the backup-state flag set but backup-eligible cleared is rejected.
- RS256 keys need a modulus of at least 2048 bits and a valid odd public exponent. (L4)
- Only known authenticator transports are stored. (input validation)
- Post-login redirect is validated on parsed scheme, host, port and Admin path instead of a string prefix, and dot segments are refused also when percent-encoded. (L5)
- A passkey confirmation token re-reads the admin's lock and active state from the database before it is accepted, like the native password check.
- Lockout **Unlock** and trusted device **Revoke** are POST-only with form key validation. (L1)
- The trusted-device cookie is scoped to the Admin cookie path instead of `/`, and trusted devices now have a defined effect (longer Admin session, see Added). (L3)
- Branding accent colours must be hex colours, and stage image URLs with CSS-breaking characters are dropped. (L7)

### Added

- **Confirm with passkey instead of "Your Password".** On Admin forms that ask for the current password (My Account, users, roles, integrations, passkey registration) admins with an active passkey click Save and confirm with a user-verified passkey. The server accepts a single-use, 5-minute token bound to the signed-in admin in place of the password; "Use my password instead" restores the required password field. While waiting for the passkey the field is a hidden input with `autocomplete="off"`, so password managers do not offer to save the token.

- **Longer Admin session on trusted devices.** New setting *Admin Session Lifetime on Trusted Devices (minutes)* (default `10080` = one week, `0` = off, max. 525600 = one year). On an active trusted device of the signed-in admin, Magento_Security's idle check and the Admin session cookie use this longer lifetime. Trusted devices never skip passkey, password or 2FA.

### Fixed

- **Passkey registration no longer fails with "Invalid Form Key".** The password step-up dispatches `admin_user_authenticate_after`, which rotates the Admin form key; the options response now returns the new key for the follow-up requests.
- **Save Role can be confirmed with a passkey.** The button has a generated id, so it is now matched on its `save` class.
- **Password logins are audited.** The dashboard always showed zero password logins; native password logins are now recorded, passkey logins keep their own audit entry.
- **Active lockouts count only blocking rows.** Rows that only track failed attempts no longer show up as an active lockout on the dashboard and in the health check.
- **Admin Session Lifetime above 24 hours now works.** Magento_Security's daily cron deleted `admin_user_session` rows idle for more than one day regardless of the configured Admin Session Lifetime, so idle admins were logged out after 24 hours even with a lifetime of a week or a year. The cleanup now keeps rows of signed-in sessions for the longest configured lifetime (Magento's Admin Session Lifetime or the trusted-device session lifetime); rows of ended sessions are still deleted after one day. Lifetimes of one day or less behave exactly as before.

### Changed

- `.phpunit.result.cache` is no longer tracked.
- Docs: reverse proxy / CDN configuration for client IP detection (L2) and an anchored fail2ban filter example.

### Upgrade notes

- **Breaking (Fail2Ban log path):** only a `.log` file below `var/log/` is accepted. No manual action is needed: `bin/magento setup:upgrade` runs the data patch `ResetUnsafeFail2BanLogPath`, which resets any other stored value to `var/log/adminpasskey_fail2ban.log`, and at runtime a disallowed value also falls back to that default (with a warning in `system.log`). If a fail2ban jail read the old location, point its `logpath` to the new file.
- Existing trusted-device cookies with path `/` remain until they expire; new ones use the Admin path.
- **Behaviour change:** *Enable Trusted Devices* is now **off by default**. Installations that never saved this setting stop recognising new trusted devices after upgrading; set it to Yes to keep using them. Existing trusted-device records stay and can be revoked in the grid.
- When Trusted Devices is enabled, an idle Admin session on a trusted device lasts up to one week by default instead of Magento's Admin Session Lifetime. Set *Admin Session Lifetime on Trusted Devices* to `0` to keep the old behaviour. Installations that had already saved *Enable Trusted Devices = Yes* keep their current session behaviour: the data patch `KeepSessionLifetimeForEnabledTrustedDevices` stores `0` for them, so a longer session is always an explicit choice. A value set in `app/etc/env.php` or `config.php` is not changed by the patch. Make sure your session storage (Redis `max_lifetime`, PHP `session.gc_maxlifetime`) keeps sessions that long, otherwise they still end earlier.

## [1.1.2] - 2026-12-07

### Added

- **SendCloud guard on password fallback.** SendCloud obtains its Admin token with a username and password, which "Enable Password Fallback: No" rejects. While `SendCloud_SendCloud` is enabled, saving the fallback as "No" is refused with a clear message, and a new *API Integrations* health check reports an error if the fallback is disabled anyway (for example via `config:set --lock-env`).

## [1.1.1] - 2026-12-07

### Fixed

- Admin password login no longer fails with a TypeError. The password fallback plugin is declared on both `Magento\Backend\Model\Auth` and `Magento\User\Model\User`, and `beforeLogin()` now accepts both subjects.

## [1.1.0] - 2026-11-02

### Security

- Passkey login now applies Magento's own account checks: role assigned, native `lock_expires`, Magento_Security user expiration and the module's account lockout. It records the login (logdate/lognum), flags expired passwords and registers the Magento_Security `admin_user_session` (including "terminate other sessions"). (H1, H2)
- Passkey registration requires re-entering the current Admin password (single-use step-up, max. 5 minutes). Wrong passwords count towards the account lockout. Every new passkey sends a security-alert email to the account owner. (H3)
- A passkey only replaces Magento 2FA when the authenticator performed user verification (PIN/biometrics). Without UV, Magento 2FA still follows. (H4)
- WebAuthn challenges are consumed with an atomic conditional `UPDATE`, and the sign counter is updated conditionally, so a concurrent replay can no longer succeed twice. (M1)
- "Password fallback: No" is enforced on the server (plugins on `Magento\Backend\Model\Auth::login()` and `Magento\User\Model\User::authenticate()`, which also covers the admin REST token endpoints), with an exception for recovery mode. (M2)
- `general/enabled = 0` now also disables the passkey login and registration endpoints. (M3)
- Uploaded SVG branding assets are rebuilt by the allowlist sanitizer `enshrined/svg-sanitize` and checked again on entity-decoded markup. Non-UTF-8 SVGs, `<style>`, `data:` and external references are rejected. (M4)
- Failed attempts are counted in separate rows per account, username and IP. A successful login only releases the rows of the signed-in account, never an IP row. The username-lockout trade-off is documented. (M5)

### Changed

- `composer.json` no longer contains a `version` field; the version comes from the git tag.
- `composer.json` now requires `2tvenom/cborencode`, `enshrined/svg-sanitize`, `magento/module-config`, `magento/module-store`, `magento/module-media-storage` and `magento/module-security`. (M6)
- `AdminSessionCreatorInterface::login()` takes a second argument `$userVerified`, and `CredentialRepositoryInterface` gains `updateSignCount()`.

## [1.0.1] - 2026-07-04

### Added

- **Login Page Language** — configure the Admin login page locale before sign-in:
  - *Auto-detect (browser)* matches `Accept-Language` against deployed backend locales, falling back to `en_US`
  - Force any deployed backend locale (same list as Interface Locale)
- `Model/Config/Source/LoginLanguage` and `Plugin/Backend/Locale/LoginLocale` for login-page locale resolution
- Bundled default **Image Deck** stage artwork (`passkey-stage-light.png`, `passkey-stage-dark.png`)
- Full documentation in `docs/` with screenshots in `assets/`

### Changed

- **Login Page Design** configuration consolidated:
  - Shared copy fields (headline, description, passkey button label, sign-in title/subtitle, passkey button subtitle, password 2FA notice) live on **Login Page Design**
  - **Spotlight Layout Content** subsection removed — Spotlight uses shared fields only
  - **Split Console Layout Content** reduced to brand headline only
  - **Image Deck Layout Content** — stage images, authentication label, footer text
- Login templates and CSS updated for Image Deck and Split Console layouts
- i18n strings updated across `en_US`, `nl_NL`, `de_DE`, `es_ES`, `fr_FR`, `it_IT`
- README and composer description updated for enterprise positioning

### Upgrade notes

```bash
composer update falconmedia/magento2-admin-passkey
bin/magento setup:upgrade
bin/magento cache:flush
```

Review **Stores → Configuration → Security → Admin Passkey → General → Login Page Language** after upgrade.

## [1.0.0] - 2026-07-04

### Added

Initial release — enterprise Magento 2 Admin security suite:

- Passkey (WebAuthn) login for Admin UI with username/password and Magento 2FA fallback
- Three login layouts: Spotlight, Split Console, Image Deck
- Passkey setup wizard and My Account passkey management
- Trusted devices, lockouts, emergency recovery
- Migration dashboard, security dashboard widget, security score engine
- Health check, diagnostics, scheduled cleanup, Fail2Ban logging
- White-label branding, email templates, audit logging
- CLI commands (`adminpasskey:*`)
- Admin reports and system menu pages

[Unreleased]: https://github.com/falconmedia/magento2-admin-passkey/compare/v1.2.1...HEAD
[1.2.1]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.2.1
[1.2.0]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.2.0
[1.1.2]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.1.2
[1.1.1]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.1.1
[1.1.0]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.1.0
[1.0.1]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.0.1
[1.0.0]: https://github.com/falconmedia/magento2-admin-passkey/releases/tag/v1.0.0

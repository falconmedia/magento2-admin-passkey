# My Account Passkeys

Manage passkeys from the standard Magento Admin account settings page.

**Path:** System → **My Account**

![My Account passkey management](../assets/my-account-passkey-management.png)

Passkeys are integrated into the existing account form — there is no separate menu item.

## Register a passkey

1. Open **System → My Account**.
2. Enter **Your Password** in the *Current User Identity Verification* field (required to authorize changes).
3. Click **Add passkey**.
4. Complete the WebAuthn ceremony and name the passkey in the wizard.

## Passkey table

| Column | Description |
|--------|-------------|
| Name | User-defined label |
| Device | Authenticator / attestation metadata |
| Created At | Registration timestamp |
| Last Used At | Most recent successful login with this passkey |
| Status | Active or revoked |
| Actions | **Rename**, **Revoke** |

## Rename

Updates the display name only. Does not affect the underlying WebAuthn credential.

## Revoke

Permanently disables the passkey. The credential cannot be used for login afterward. Revocation is recorded in the [audit log](admin-reports.md#audit-log).

> Revoke lost or compromised passkeys promptly. Ensure at least one other passkey or password fallback remains before revoking your last credential.

## ACL

Managing your own passkeys requires access to the Admin account page. Revoking or viewing other users' passkeys may require additional permissions depending on your Magento role setup.

## Confirm with passkey instead of "Your Password"

Magento asks for **Your Password** before sensitive changes (My Account, users, roles, integrations, registering a new passkey). Admins with an active passkey no longer have to type it:

1. The **Your Password** field is hidden and no longer required in the browser.
2. Click **Save** as usual. The browser asks for your passkey (fingerprint, face or PIN).
3. After a successful confirmation the form is submitted.

Click **Use my password instead** to show the field again; it is then required as before. The field also comes back automatically when the passkey fails or the browser has no passkey support.

Security:

- The confirmation needs **user verification** (PIN or biometrics) on one of **your own** passkeys, whatever the WebAuthn user-verification setting is.
- The server issues a random one-time token, stored only as a hash in your Admin session. It is valid for 5 minutes, only for the signed-in admin, and only once. Any wrong attempt drops it.
- The token is only accepted in `User::performIdentityCheck()` (the "Your Password" check), never at login. It is not passed to Magento's `admin_user_authenticate_after` event, so it can never be stored as a password. The account lock, active and role checks still apply. Without a valid token or the correct password the save is refused on the server.
- Confirmations are logged in the audit log as **Passkey Confirmation** (`identity_step_up`), separate from passkey logins.
- Rate limited per admin; a locked account cannot confirm.

## Related topics

- [Onboarding](onboarding.md) — mandatory first-time setup
- [Passkey setup wizard](passkey-setup-wizard.md) — registration UI
- [Trusted devices](trusted-devices.md) — browser trust separate from passkeys

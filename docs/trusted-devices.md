# Trusted Devices

Remember trusted browsers so admins stay signed in longer on their own devices.

**Path:** Stores → Configuration → Security → Admin Passkey → **Trusted Devices**

![Trusted devices configuration](../assets/config-trusted-devices.png)

## Settings

| Field | Default | Description |
|-------|---------|-------------|
| Enable Trusted Devices | No | Master switch for browser trust tracking. Off by default; set to Yes to use trusted devices and the longer Admin session. |
| Trusted Device Lifetime (days) | 30 | How long a trusted device remains valid before re-verification is required. |
| Successful Logins Before Trust | 3 | Number of successful logins from a browser before it is remembered as trusted. |
| Admin Session Lifetime on Trusted Devices (minutes) | 10080 (1 week) | Idle time before the Admin session ends on a trusted device. `0` = Magento's own **Admin Session Lifetime**. Only used when longer than Magento's setting. Maximum 525600 (one year), the same limit as Magento's own setting. The admin decides. |

## Admin UI

**System → Admin Passkey → Trusted Devices** lists remembered devices per administrator. ACL: `FalconMedia_AdminPasskey::trusted_devices`.

Admins can review which browsers have been trusted and revoke trust when a device is lost or shared.

## How trust works

1. Admin logs in successfully (passkey or password + 2FA).
2. After the configured number of successful logins from the same browser fingerprint, the device is marked trusted.
3. On a trusted device the Admin session stays active for the trusted-device session lifetime instead of Magento's (shorter) Admin Session Lifetime. A trusted device never skips the passkey, the password or 2FA.
4. After the device lifetime expires, the browser must re-establish trust through successful logins.

### Longer Admin session

- Applies only when the request carries the device cookie of an **active, unexpired** trusted device that belongs to the **signed-in** admin. Any other case uses Magento's lifetime.
- Revoking a device takes effect on the next request: an idle session older than Magento's lifetime then ends.
- Magento_Security's idle check (`admin_user_session`) and the Admin session cookie both use the longer lifetime. Cron and CLI keep Magento's lifetime.
- Magento_Security's daily cron normally deletes `admin_user_session` rows not updated for one day. The module keeps those rows for the longest configured lifetime (this setting or Magento's own Admin Session Lifetime), so a lifetime above 24 hours really works.
- Make sure your session storage keeps sessions at least this long (Redis `max_lifetime` / PHP `session.gc_maxlifetime`), otherwise the session can still disappear earlier.
- The device cookie (`fm_adminpasskey_td`) is HttpOnly, Secure, SameSite=Lax and limited to the Admin path. Only its hash is stored.

Trust is per browser / device, not per passkey. Passkey registration is separate — see [My Account passkeys](my-account-passkeys.md).

## Related topics

- [Security dashboard widget](security-dashboard-widget.md) — Trusted Devices card
- [Cleanup](cleanup.md) — expired trust record retention (via audit/challenge policies)

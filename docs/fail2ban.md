# Fail2Ban

Write parseable log lines for external Fail2Ban jails to consume.

**Path:** Stores → Configuration → Security → Admin Passkey → **Fail2Ban**

![Fail2Ban configuration](../assets/config-fail2ban.png)

## Settings

| Field | Default | Description |
|-------|---------|-------------|
| Enable Fail2Ban Logging | Yes | Write Fail2Ban-compatible log entries on failed logins and lockouts. |
| Fail2Ban Log Path | `var/log/adminpasskey_fail2ban.log` | Path relative to the Magento root. Must be a `.log` file below `var/log/`; other locations are refused on save. An older stored value outside `var/log/` is reset to the default by `setup:upgrade` and falls back to the default at runtime. |

## Log format

One line per event:

```
2026-12-04 10:00:00 FalconMedia_AdminPasskey event=login_failed ip=203.0.113.7 user="admin" admin_id=- method=password
```

- `event`: `login_failed`, `lockout` or `brute_force_detected`
- `ip`: client IP as resolved by Magento (see [Lockout](lockout.md) for reverse proxies)
- `user`: submitted username. Only letters, digits and `. _ @ + -` are kept; everything else (spaces, `=`, quotes) becomes `_`, so a username can never fake a second `ip=` field.

Example use cases:

- Ban IPs after N failed passkey or password attempts within a window
- Alert on repeated lockout events from the same subnet

## Sample Fail2Ban setup

1. Enable logging in Admin Passkey config.
2. Create a filter pointing at `adminpasskey_fail2ban.log`.
3. Attach a jail with `logpath` set to `{magento_root}/var/log/adminpasskey_fail2ban.log`.
4. Reload Fail2Ban: `fail2ban-client reload`.

Example filter (`/etc/fail2ban/filter.d/magento-adminpasskey.conf`). Anchor on the fixed prefix so only the real `ip=` field is matched:

```ini
[Definition]
failregex = ^\S+ \S+ FalconMedia_AdminPasskey event=(?:login_failed|lockout|brute_force_detected) ip=<HOST> 
ignoreregex =
```

## Related topics

- [Lockout](lockout.md) — account-level throttling (complements IP-level Fail2Ban)
- [Cleanup](cleanup.md) — log rotation is handled by Magento/logrotate, not module cleanup

# zenX Login as Customer

Secure admin impersonation for support and placing orders for a customer.

- Admin: **Customers > zenX Login as Customer**, plus a **Login as Customer** button on
  the Customers detail panel (replaces the core Place Order button).
- Only allow-listed admin profiles can launch (default Superuser profile 1).
  Granting the admin page to another profile is not enough on its own.
- Launch requires the admin CSRF token, a confirmation, and a reason
  (reason requirement can be turned off in settings).
- The catalog receives a random 256-bit token by POST. Only its SHA-256
  hash is stored; it is single-use and expires in 5 minutes by default.
- The storefront session is bannered, time-boxed (60 minutes by default),
  has an Exit button, blocks password/account-detail changes by default,
  and sets `emp_admin_id` so orders are attributed to the admin.
- Audit table `zenx_login_as_customer_audit` records admin, customer,
  reason, status, timestamps and IPs. Uninstall keeps the audit table.

Note: Zen Cart core EMP settings (`EMP_LOGIN_ADMIN_ID`,
`EMP_LOGIN_ADMIN_PROFILE_ID`, `EMP_LOGIN_AUTOMATIC`) are separate. The core
admin-password-as-customer-password path remains governed by those settings;
disable them if you want this module to be the only impersonation path.

## Changelog

- v1.0.4 (2026-12-21): admin tabs Launch/Settings/Audit Log, sectioned settings, search, sticky save, dark/light. Layout only.
- v1.0.3 (2026-12-18): single session banner — Zen Cart core's duplicate
  "Currently shopping for ..." header message is suppressed while the
  plugin banner (with Exit) shows. Order attribution via `emp_admin_id`
  is unchanged.


## Install / upgrade
Copy `ZenxLoginAsCustomer` into `zc_plugins/` (so the plugin lives at
`zc_plugins/ZenxLoginAsCustomer/v1.0.6/`), then Admin > Modules > Plugin
Manager > Install (or Upgrade). Default: Superuser profile (1) only;
adjust the allow-listed profiles and time boxes in
Customers > zenX Login as Customer settings.

## Disable / uninstall
Plugin Manager > Disable stops new launches (an already-launched
bannered session still expires on its time box). Plugin Manager >
Uninstall removes the admin pages and settings; the
`zenx_login_as_customer_audit` table is kept for accountability.
Purge (optional, after backup):
`DROP TABLE IF EXISTS zenx_login_as_customer_audit;`
(add your DB_PREFIX if your store uses one).

## External services
None. No external calls, no tracking.

## License
GPL-2.0-or-later. See LICENSE.

## Compatibility and changelog

- **v1.0.5 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). Customer lookup no longer requires the customers.activation_required column (Zen Cart 2.2.x) or COWOA_account (guest-checkout add-on); both are used when present. No settings or data changes.


## v1.0.6 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.

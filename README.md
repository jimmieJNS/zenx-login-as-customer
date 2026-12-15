# zenX Login as Customer

Secure admin impersonation for support and placing orders for a customer.

- Admin: **Customers > Login as Customer**, plus a **Login as Customer** button on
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
- Audit table `jns_login_as_customer_audit` records admin, customer,
  reason, status, timestamps and IPs. Uninstall keeps the audit table.

Note: Zen Cart core EMP settings (`EMP_LOGIN_ADMIN_ID`,
`EMP_LOGIN_ADMIN_PROFILE_ID`, `EMP_LOGIN_AUTOMATIC`) are separate. The core
admin-password-as-customer-password path remains governed by those settings;
disable them if you want this module to be the only impersonation path.

## Install

1. Back up your store files and database first, and test on a copy of your store if you can.
2. Unzip the package and upload the `JnsLoginAsCustomer` folder into your Zen Cart `zc_plugins/` directory so the plugin files sit at exactly `zc_plugins/JnsLoginAsCustomer/v1.0.0/` (with `manifest.php` inside that `v1.0.0` folder). Do not copy its `admin/` or `catalog/` files into your store's core folders — this is an encapsulated plugin and no core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX Login as Customer**, and click **Install**.
4. If your admin profile does not see the new menu item, go to **Admin > Admins > Admin Profiles**, edit your profile, and tick the new page (the Superuser profile is granted automatically).
5. Check **Customers > Login as Customer** settings: by default only admin profile 1 (Superuser) may launch, a reason is required, tokens expire in 5 minutes and sessions in 60 minutes.

## Upgrade

1. Back up files and database.
2. Replace the contents of `zc_plugins/JnsLoginAsCustomer/v1.0.0/` with the new package's `v1.0.0` contents (or, for a future version, upload the new version folder beside the old one, e.g. `zc_plugins/JnsLoginAsCustomer/v1.1.0/`).
3. In **Modules > Plugin Manager**, run **Upgrade** if offered, otherwise **Install** again. The installer is idempotent: existing tables, settings and data are kept, and only missing pieces are created.
- On a store with a `DB_PREFIX`, an unprefixed audit table left by a pre-fix build is adopted (renamed) automatically.
- Settings live in configuration keys starting `JNS_LOGIN_AS_CUSTOMER_`; upgrades keep your values.

## Uninstall

In **Modules > Plugin Manager**, select **zenX Login as Customer** and click **Uninstall**, then delete the `zc_plugins/JnsLoginAsCustomer/` folder if Plugin Manager leaves it behind. Uninstalling removes the admin page registration and deletes the `JNS_LOGIN_AS_CUSTOMER_*` configuration keys. It deliberately keeps the audit table (below) for accountability.

## Purge / data retention

Retained after uninstall: table `prefix_jns_login_as_customer_audit` (who impersonated whom, reason, timestamps, IPs, token hashes — tokens themselves are never stored). No files are written outside the plugin folder. Reinstalling reuses the audit history; settings return to defaults because uninstall deletes the configuration keys.

To purge completely, uninstall first, then run:

```sql
DROP TABLE IF EXISTS prefix_jns_login_as_customer_audit;
DELETE FROM prefix_configuration WHERE configuration_key LIKE 'JNS\_LOGIN\_AS\_CUSTOMER\_%';
DELETE FROM prefix_configuration_group WHERE configuration_group_title = 'zenX Login as Customer';
```

In the SQL below, replace `prefix_` with your store's actual `DB_PREFIX` value from `includes/configure.php` (on many stores it is empty, in which case delete `prefix_` entirely). Take a database backup before running any purge SQL; purging is permanent and cannot be undone by reinstalling.

## External services

None. This plugin makes no external calls and sends no data to any third party. It works entirely inside your store: the one-time token is POSTed from your admin to your own storefront, and only its SHA-256 hash is stored. Note Zen Cart core EMP settings (`EMP_LOGIN_ADMIN_ID`, `EMP_LOGIN_ADMIN_PROFILE_ID`, `EMP_LOGIN_AUTOMATIC`) are separate from this plugin; disable them if this should be the only impersonation path.

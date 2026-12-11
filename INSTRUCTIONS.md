# zenX Login as Customer — Instructions

Version v1.0.0 · Requires Zen Cart 2.2.0, 2.2.1 or 2.2.2 · Author: zenX

## What it does

Secure admin **Login as Customer / Place Order**. Only allow-listed admin profiles can use it. Launch is CSRF-protected from **Customers > Login as Customer** or the Customers detail button, with a one-time hashed POST token (never in a URL), a required reason, a time-boxed bannered storefront session with an Exit button, sensitive account changes blocked while impersonating, orders attributed to the admin, and a full audit log.

## Requirements

Zen Cart 2.2.x only. No other plugin required. Only give access to admin profiles you trust.

## Install

1. In your Zen Cart admin, go to **Modules > Plugin Manager**.
2. If the plugin is already listed, skip to step 4. Otherwise, upload the
   plugin folder (`JnsLoginAsCustomer`) into your store's
   `zc_plugins/` directory, keeping the version folder inside it
   (`zc_plugins/JnsLoginAsCustomer/v1.0.0/`).
3. In **Modules > Plugin Manager**, find the plugin in the list and click
   **Install**. The installer creates the tables and settings it needs.
4. If your admin profile does not see the new menu item, go to
   **Admin > Admins > Admin Profiles**, edit your profile, and tick the
   new page.
5. Test on a copy of your store first if you can, and take a backup
   (files + database) before installing any plugin.

## Uninstall

Go to **Modules > Plugin Manager**, select the plugin and click
**Uninstall**. Uninstalling removes the plugin's files from the store
and its admin pages. Check the plugin's own notes below for anything
it stores in the database that uninstalling does or does not remove.

## Configure

Settings live in admin configuration (keys start with `JNS_LOGIN_AS_CUSTOMER_`):
- **Login as Customer Enabled** (default on).
- **Allowed Admin Profile IDs** — comma list, default `1` (Superuser only). Add another profile ID only if that profile should be allowed.
- **One-Time Token Lifetime (minutes)** — default 5.
- **Customer Session Limit (minutes)** — default 60.
- **Require Reason** (default on) — the admin must give a reason before launching.
- **Block Password/Account Changes While Impersonating** (default on).

## How to use it

1. Go to **Customers > Login as Customer** (or the Login as Customer button on a customer record).
2. Pick the customer, enter the reason, and launch. The storefront opens bannered as that customer, with an Exit button and a time limit.
3. Help the customer or place their order. Password and account changes are blocked while you are impersonating them.
4. Click Exit to return to admin. Every launch is written to the audit log.

Day to day: use it when a customer phones in an order or needs help with their account, instead of asking for their password.

## Notes and conflicts

Never share the launch link — it is a one-time token. Review the audit log regularly to see who used it and why.
## Tested on a clean store

Test-installed Dec 11, 2026 on a fresh Zen Cart 2.2.2 store with only the demo catalog. The customer search originally assumed the Checkout Without Account (COWOA) plugin was installed and crashed with `Unknown column 'COWOA_account'` on a stock store. Fixed: the plugin now checks whether that column exists and treats a store without it as having no guest/checkout-only accounts.

---
*zenX plugin for Zen Cart. Install on a test copy of your store first, and keep a backup.*

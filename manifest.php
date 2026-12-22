<?php
return [
    'pluginVersion' => 'v1.0.4',
    'pluginName' => 'zenX Login as Customer',
    'pluginDescription' => 'Secure admin Login as Customer / Place Order: allow-listed admin profiles only, CSRF-protected launch from Customers > Login as Customer or the Customers detail button, one-time hashed POST token (never in a URL), required reason, time-boxed bannered storefront session with Exit, sensitive account changes blocked, orders attributed to the admin, and a full audit log.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.4 2026-12-21: admin page restyled - Launch/Settings/Audit Log tabs, sectioned settings, search, sticky save, dark/light. Layout only. v1.0.3 2026-12-18: single session banner - core duplicate "Currently shopping for" header message suppressed while the plugin banner shows (emp_admin_id order attribution unchanged). v1.0.2 2026-12-17: installer migrates any legacy plugin registration, version history, admin page/profile access and stored set_function references, preserving configuration keys, tables, settings and all merchant data. v1.0.2 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-10 (staging)',
    'github_repo' => '',
    'pluginGroups' => [],
];

<?php
return [
    'pluginVersion' => 'v1.0.0',
    'pluginName' => 'zenX Login as Customer',
    'pluginDescription' => 'Secure admin Login as Customer / Place Order: allow-listed admin profiles only, CSRF-protected launch from Customers > Login as Customer or the Customers detail button, one-time hashed POST token (never in a URL), required reason, time-boxed bannered storefront session with Exit, sensitive account changes blocked, orders attributed to the admin, and a full audit log.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.0 initial release 2026-12-10; 2026-12-14 vanilla-stock fix (still v1.0.0, never published): integer pluginId, DB_PREFIX/core-table constants with legacy-table adoption where the plugin owns tables, guarded optional dependencies, complete Install/Upgrade/Uninstall/Purge/External-services documentation',
    'github_repo' => '',
    'pluginGroups' => [],
];

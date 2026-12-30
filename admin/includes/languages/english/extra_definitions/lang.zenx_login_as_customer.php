<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// Moved to the Customers menu 2026-12-10; old Tools key kept as a legacy alias.
return [
    'BOX_CUSTOMERS_ZENX_LOGIN_AS_CUSTOMER' => 'zenX Login as Customer',
    'BOX_TOOLS_ZENX_LOGIN_AS_CUSTOMER' => 'zenX Login as Customer',
];

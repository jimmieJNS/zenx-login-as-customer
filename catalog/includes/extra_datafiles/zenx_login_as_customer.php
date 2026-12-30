<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_LOGIN_AS_CUSTOMER')) define('FILENAME_ZENX_LOGIN_AS_CUSTOMER', 'zenx_login_as_customer');
if (!defined('TABLE_ZENX_LOGIN_AS_CUSTOMER_AUDIT')) define('TABLE_ZENX_LOGIN_AS_CUSTOMER_AUDIT', DB_PREFIX . 'zenx_login_as_customer_audit');
// Legacy alias for cross-plugin/template references (dual-read).
if (!defined('FILENAME_JNS_LOGIN_AS_CUSTOMER')) define('FILENAME_JNS_LOGIN_AS_CUSTOMER', 'zenx_login_as_customer');
// Preserved configuration keys keep their legacy names; zenX-named aliases dual-read them.
foreach (['ENABLED','ALLOWED_PROFILES','TOKEN_MINUTES','SESSION_MINUTES','REQUIRE_REASON','BLOCK_SENSITIVE'] as $zenxLacKey) { if (!defined('ZENX_LOGIN_AS_CUSTOMER_' . $zenxLacKey) && defined('JNS_LOGIN_AS_CUSTOMER_' . $zenxLacKey)) define('ZENX_LOGIN_AS_CUSTOMER_' . $zenxLacKey, constant('JNS_LOGIN_AS_CUSTOMER_' . $zenxLacKey)); }

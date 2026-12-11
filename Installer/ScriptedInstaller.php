<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs()
    {
        return [
            'JNS_LOGIN_AS_CUSTOMER_ENABLED' => ['Login as Customer Enabled', '1'],
            'JNS_LOGIN_AS_CUSTOMER_ALLOWED_PROFILES' => ['Allowed Admin Profile IDs (comma list)', '1'],
            'JNS_LOGIN_AS_CUSTOMER_TOKEN_MINUTES' => ['One-Time Token Lifetime (minutes)', '5'],
            'JNS_LOGIN_AS_CUSTOMER_SESSION_MINUTES' => ['Customer Session Limit (minutes)', '60'],
            'JNS_LOGIN_AS_CUSTOMER_REQUIRE_REASON' => ['Require Reason', '1'],
            'JNS_LOGIN_AS_CUSTOMER_BLOCK_SENSITIVE' => ['Block Password/Account Changes While Impersonating', '1'],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsLoginAsCustomerManager.php';
        JnsLoginAsCustomerManager::ensureSchema();

        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_id = 904");
        if ($check->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_id, configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES (904, 'zenX Login as Customer', 'Login as Customer settings (Customers > Login as Customer)', 904, 0)");
        } else {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP
                . " SET configuration_group_title = 'zenX Login as Customer', visible = 0"
                . " WHERE configuration_group_id = 904");
        }
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Customers > Login as Customer.',
                'configuration_group_id' => 904,
                'sort_order' => $sort++,
            ]);
        }
        // Moved to the Customers menu 2026-12-10 (was Tools, sort 21):
        // deregister both keys so a stale Tools registration can never linger.
        zen_deregister_admin_pages(['toolsJnsLoginAsCustomer', 'customersJnsLoginAsCustomer']);
        zen_register_admin_page('customersJnsLoginAsCustomer', 'BOX_CUSTOMERS_JNS_LOGIN_AS_CUSTOMER',
            'FILENAME_JNS_LOGIN_AS_CUSTOMER', '', 'customers', 'Y', 6);
        // Superuser profile only by default; the manager also enforces the
        // allow-listed profiles setting on every launch.
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'customersJnsLoginAsCustomer')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        // Keep jns_login_as_customer_audit for accountability.
        zen_deregister_admin_pages(['toolsJnsLoginAsCustomer', 'customersJnsLoginAsCustomer']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        parent::executeUninstall();
    }
}

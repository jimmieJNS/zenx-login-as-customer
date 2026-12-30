<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys)
     *  arrived in Zen Cart 2.0.1; on 2.0.0 do the same work directly. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $exists = $db->Execute("SELECT configuration_id FROM " . $configTable
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($configTable, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . $configTable
            . " WHERE configuration_key IN ('" . $list . "')");
    }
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


    /** Rename legacy (pre-zenx_) tables to zenx_ names, preserving data.
     *  Runs on install/upgrade before schema creation. If both legacy and
     *  zenx_ tables exist, nothing is renamed or dropped. */
    private function zenxRenameLegacyTables(): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $map = ['jns_login_as_customer_audit' => 'zenx_login_as_customer_audit'];
        $exists = function (string $t) use ($db): bool {
            $r = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . zen_db_input($t) . "'");
            return (int)$r->fields['c'] > 0;
        };
        foreach ($map as $legacy => $new) {
            foreach (array_unique([$prefix . $legacy, $legacy]) as $from) {
                $to = $prefix . $new;
                if ($from !== $to && $exists($from) && !$exists($to) && !$exists($new)) {
                    $db->Execute("RENAME TABLE `" . $from . "` TO `" . $to . "`");
                    break;
                }
            }
        }
    }

    /**
     * Rename migration: releases before v1.0.2 shipped under the legacy
     * plugin folder/identity JnsLoginAsCustomer; this release ships as ZenxLoginAsCustomer.
     * Configuration keys, tables, settings and merchant data are
     * preserved untouched. This removes the legacy plugin registration,
     * moves version history and admin-profile access to the new
     * identity, deregisters the legacy admin page(s), and rewrites any
     * stored set_function/use_function strings that named legacy
     * classes/functions. The legacy strings in this one method are the
     * only place the old identity remains, solely to find and migrate
     * it. After installing v1.0.2 the old plugin folder can be deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacyKey = 'JnsLoginAsCustomer';
        $legacyPages = ['customersJnsLoginAsCustomer', 'toolsJnsLoginAsCustomer'];
        $newPage = 'customersZenxLoginAsCustomer';
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $exists = static function (string $table) use ($db): bool {
            $row = $db->Execute("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . zen_db_input($table) . "' LIMIT 1");
            return !$row->EOF;
        };
        $versionsTable = defined('TABLE_PLUGIN_CONTROL_VERSIONS') ? TABLE_PLUGIN_CONTROL_VERSIONS : $prefix . 'plugin_control_versions';
        if ($exists($versionsTable)) {
            $db->Execute("INSERT IGNORE INTO " . $versionsTable . " (unique_key, version, author, zc_versions, infs) SELECT 'ZenxLoginAsCustomer', version, 'zenX', zc_versions, infs FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
            $db->Execute("DELETE FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL') ? TABLE_PLUGIN_CONTROL : $prefix . 'plugin_control';
        if ($exists($pluginTable)) {
            $db->Execute("DELETE FROM " . $pluginTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES') ? TABLE_ADMIN_PAGES_TO_PROFILES : $prefix . 'admin_pages_to_profiles';
        foreach ($legacyPages as $legacyPage) {
            if ($newPage !== null && $exists($profilesTable)) {
                $db->Execute("INSERT IGNORE INTO " . $profilesTable . " (profile_id, page_key) SELECT profile_id, '" . zen_db_input($newPage) . "' FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
                $db->Execute("DELETE FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
            }
        }
        if ($legacyPages !== [] && function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages($legacyPages);
        }
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $prefix . 'configuration';
        if ($exists($configTable)) {
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM " . $configTable . " WHERE set_function LIKE '%jns%' OR set_function LIKE '%Jns%' OR use_function LIKE '%jns%' OR use_function LIKE '%Jns%'");
            $map = ['JnsLoginAsCustomer' => 'ZenxLoginAsCustomer', 'jns_lac_' => 'zenx_lac_'];
            while (!$rows->EOF) {
                $set = str_replace(array_keys($map), array_values($map), (string)($rows->fields['set_function'] ?? ''));
                $use = str_replace(array_keys($map), array_values($map), (string)($rows->fields['use_function'] ?? ''));
                if ($set !== (string)($rows->fields['set_function'] ?? '') || $use !== (string)($rows->fields['use_function'] ?? '')) {
                    $db->Execute("UPDATE " . $configTable . " SET set_function = '" . zen_db_input($set) . "', use_function = '" . zen_db_input($use) . "' WHERE configuration_id = " . (int)$rows->fields['configuration_id']);
                }
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxLoginAsCustomerManager.php';
        ZenxLoginAsCustomerManager::ensureSchema();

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
            $this->zenxAddConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Customers > Login as Customer.',
                'configuration_group_id' => 904,
                'sort_order' => $sort++,
            ]);
        }
        // Moved to the Customers menu 2026-12-10 (was Tools, sort 21):
        // deregister both keys so a stale Tools registration can never linger.
        zen_deregister_admin_pages(['toolsZenxLoginAsCustomer', 'customersZenxLoginAsCustomer']);
        zen_register_admin_page('customersZenxLoginAsCustomer', 'BOX_CUSTOMERS_ZENX_LOGIN_AS_CUSTOMER',
            'FILENAME_ZENX_LOGIN_AS_CUSTOMER', '', 'customers', 'Y', 6);
        // Superuser profile only by default; the manager also enforces the
        // allow-listed profiles setting on every launch.
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'customersZenxLoginAsCustomer')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        zen_deregister_admin_pages(['toolsZenxLoginAsCustomer', 'customersZenxLoginAsCustomer']);
        zen_register_admin_page('customersZenxLoginAsCustomer', 'BOX_CUSTOMERS_ZENX_LOGIN_AS_CUSTOMER', 'FILENAME_ZENX_LOGIN_AS_CUSTOMER', '', 'customers', 'Y', 6);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'customersZenxLoginAsCustomer')");
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        // Keep zenx_login_as_customer_audit for accountability.
        zen_deregister_admin_pages(['toolsZenxLoginAsCustomer', 'customersZenxLoginAsCustomer', 'toolsJnsLoginAsCustomer', 'customersJnsLoginAsCustomer']);
        global $db;
        $db->Execute("DELETE FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . " WHERE page_key IN ('customersZenxLoginAsCustomer', 'customersJnsLoginAsCustomer', 'toolsJnsLoginAsCustomer')");
        $this->zenxDeleteConfigurationKeys(array_keys(self::settingDefs()));
        $this->zenxDeleteEmptyConfigurationGroup('zenX Login as Customer');
        parent::executeUninstall();
    }
}

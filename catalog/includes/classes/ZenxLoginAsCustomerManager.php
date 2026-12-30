<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Login as Customer manager.
 *
 * Security model:
 * - Only admins whose profile is allow-listed (default: Superuser profile 1)
 *   can create a login token, and only from the CSRF-protected admin page.
 * - Tokens are random 256-bit values, stored only as SHA-256 hashes,
 *   single-use, and expire in minutes. The token is POSTed to the catalog,
 *   never placed in a URL.
 * - Every creation, start, end, expiry, revocation and failed redemption
 *   that can be attributed is written to the audit table.
 * - The storefront session is time-boxed, visibly bannered, and carries
 *   emp_admin_id so orders placed in the session are attributed to the admin.
 */
class ZenxLoginAsCustomerManager
{
    public const TABLE = 'zenx_login_as_customer_audit';

    public static function table(): string
    {
        return (defined('DB_PREFIX') ? DB_PREFIX : '') . self::TABLE;
    }

    public static function ensureSchema(): void
    {
        global $db;
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::table() . " (
            id int(11) NOT NULL AUTO_INCREMENT,
            token_hash char(64) NOT NULL,
            admin_id int(11) NOT NULL DEFAULT 0,
            admin_name varchar(96) NOT NULL DEFAULT '',
            customers_id int(11) NOT NULL DEFAULT 0,
            customer_email varchar(96) NOT NULL DEFAULT '',
            reason varchar(255) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'created',
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            started_at datetime DEFAULT NULL,
            ended_at datetime DEFAULT NULL,
            end_reason varchar(64) NOT NULL DEFAULT '',
            admin_ip varchar(45) NOT NULL DEFAULT '',
            customer_ip varchar(45) NOT NULL DEFAULT '',
            user_agent varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY token_hash (token_hash),
            KEY idx_admin (admin_id),
            KEY idx_customer (customers_id),
            KEY idx_status_created (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function setting(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    public static function enabled(): bool
    {
        return self::setting('JNS_LOGIN_AS_CUSTOMER_ENABLED', '1') === '1';
    }

    public static function tokenMinutes(): int
    {
        return max(1, min(30, (int)self::setting('JNS_LOGIN_AS_CUSTOMER_TOKEN_MINUTES', '5')));
    }

    public static function sessionMinutes(): int
    {
        return max(5, min(480, (int)self::setting('JNS_LOGIN_AS_CUSTOMER_SESSION_MINUTES', '60')));
    }

    public static function requireReason(): bool
    {
        return self::setting('JNS_LOGIN_AS_CUSTOMER_REQUIRE_REASON', '1') === '1';
    }

    public static function blockSensitive(): bool
    {
        return self::setting('JNS_LOGIN_AS_CUSTOMER_BLOCK_SENSITIVE', '1') === '1';
    }

    /** @return int[] */
    public static function allowedProfileIds(): array
    {
        $raw = self::setting('JNS_LOGIN_AS_CUSTOMER_ALLOWED_PROFILES', '1');
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $id = (int)trim($part);
            if ($id > 0) $ids[] = $id;
        }
        return $ids === [] ? [1] : array_values(array_unique($ids));
    }

    /** Current admin row if signed in and allow-listed, else null. */
    public static function currentAdmin(): ?array
    {
        global $db;
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        if ($adminId <= 0) return null;
        $r = $db->Execute("SELECT admin_id, admin_name, admin_profile FROM " . TABLE_ADMIN
            . " WHERE admin_id = " . $adminId . " LIMIT 1");
        if ($r->EOF) return null;
        if (!in_array((int)$r->fields['admin_profile'], self::allowedProfileIds(), true)) return null;
        return [
            'admin_id' => (int)$r->fields['admin_id'],
            'admin_name' => (string)$r->fields['admin_name'],
            'admin_profile' => (int)$r->fields['admin_profile'],
        ];
    }

    /** customers.activation_required arrived in Zen Cart 2.2.x and
     *  COWOA_account only exists with a guest-checkout add-on, so both
     *  columns are optional: select 0 when absent. */
    private static function customerColumn(string $column): string
    {
        static $cache = [];
        if (!isset($cache[$column])) {
            global $db;
            $table = defined('TABLE_CUSTOMERS') ? TABLE_CUSTOMERS
                : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'customers';
            $r = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.COLUMNS"
                . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"
                . $db->prepare_input($table) . "' AND COLUMN_NAME = '"
                . $db->prepare_input($column) . "'");
            $cache[$column] = ((int)$r->fields['c'] > 0);
        }
        return $cache[$column] ? $column : '0 AS ' . $column;
    }

    private static function customerColumns(): string
    {
        return 'customers_id, customers_firstname, customers_lastname,'
            . ' customers_email_address, customers_authorization, '
            . self::customerColumn('activation_required') . ', '
            . self::customerColumn('COWOA_account');
    }

    public static function customer(int $customersId): ?array
    {
        global $db;
        if ($customersId <= 0) return null;
        $r = $db->Execute("SELECT " . self::customerColumns()
            . " FROM " . TABLE_CUSTOMERS . " WHERE customers_id = " . $customersId . " LIMIT 1");
        if ($r->EOF) return null;
        return $r->fields;
    }

    public static function customerBlockReason(?array $customer): string
    {
        if ($customer === null) return 'Customer not found.';
        if (trim((string)$customer['customers_email_address']) === '') return 'Guest/checkout-only account cannot be impersonated.';
        if (!empty($customer['COWOA_account'])) return 'Guest/checkout-only account cannot be impersonated.';
        if ((int)$customer['customers_authorization'] === 4) return 'Account is banned.';
        if (!empty($customer['activation_required'])) return 'Account activation is still required.';
        return '';
    }

    public static function searchCustomers(string $q, int $limit = 25): array
    {
        global $db;
        $limit = max(1, min(100, $limit));
        $where = "customers_email_address <> ''";
        if (self::customerColumn('COWOA_account') === 'COWOA_account') {
            $where .= " AND COWOA_account = 0";
        }
        $q = trim($q);
        if ($q !== '') {
            if (ctype_digit($q)) {
                $where .= " AND customers_id = " . (int)$q;
            } else {
                $like = zen_db_input('%' . $q . '%');
                $where .= " AND (customers_firstname LIKE '" . $like . "'"
                    . " OR customers_lastname LIKE '" . $like . "'"
                    . " OR customers_email_address LIKE '" . $like . "')";
            }
        }
        $r = $db->Execute("SELECT " . self::customerColumns()
            . " FROM " . TABLE_CUSTOMERS . " WHERE " . $where
            . " ORDER BY customers_lastname, customers_firstname, customers_id LIMIT " . $limit);
        $rows = [];
        foreach ($r as $row) $rows[] = $row;
        return $rows;
    }

    /** Create a one-time token. Returns [plainToken, auditId]. */
    public static function createToken(array $admin, array $customer, string $reason): array
    {
        global $db;
        self::ensureSchema();
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $db->Execute("INSERT INTO " . self::table()
            . " (token_hash, admin_id, admin_name, customers_id, customer_email, reason, status,"
            . " created_at, expires_at, admin_ip, user_agent) VALUES ('" . $hash . "', "
            . (int)$admin['admin_id'] . ", '" . zen_db_input((string)$admin['admin_name']) . "', "
            . (int)$customer['customers_id'] . ", '"
            . zen_db_input((string)$customer['customers_email_address']) . "', '"
            . zen_db_input(substr(trim($reason), 0, 255)) . "', 'created', UTC_TIMESTAMP(),"
            . " DATE_ADD(UTC_TIMESTAMP(), INTERVAL " . self::tokenMinutes() . " MINUTE), '"
            . zen_db_input(substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)) . "', '"
            . zen_db_input(substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)) . "')");
        return [$token, (int)$db->Insert_ID()];
    }

    /**
     * Redeem a token exactly once.
     * Returns ['audit'=>row, 'customer'=>row] or ['error'=>message].
     */
    public static function redeem(string $token): array
    {
        global $db;
        self::ensureSchema();
        if (!self::enabled()) return ['error' => 'Login as Customer is disabled.'];
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return ['error' => 'Invalid login token.'];
        $hash = hash('sha256', $token);
        // Admin and catalog DB sessions use different time zones on this
        // install, so all audit timestamps use UTC_TIMESTAMP() consistently.
        $r = $db->Execute("SELECT *, (expires_at > UTC_TIMESTAMP()) AS token_not_expired FROM " . self::table()
            . " WHERE token_hash = '" . $hash . "' LIMIT 1");
        if ($r->EOF) return ['error' => 'Invalid login token.'];
        $audit = $r->fields;
        if ((string)$audit['status'] !== 'created') {
            return ['error' => 'This login link has already been used or revoked.'];
        }
        if (empty($audit['token_not_expired'])) {
            $db->Execute("UPDATE " . self::table()
                . " SET status = 'expired', ended_at = UTC_TIMESTAMP(), end_reason = 'token_expired'"
                . " WHERE id = " . (int)$audit['id'] . " AND status = 'created'");
            return ['error' => 'This login link has expired. Create a new one in admin.'];
        }
        $customer = self::customer((int)$audit['customers_id']);
        $block = self::customerBlockReason($customer);
        if ($block !== '') {
            $db->Execute("UPDATE " . self::table()
                . " SET status = 'failed', ended_at = UTC_TIMESTAMP(), end_reason = '"
                . zen_db_input(substr($block, 0, 64)) . "' WHERE id = " . (int)$audit['id']
                . " AND status = 'created'");
            return ['error' => $block];
        }
        // Atomic single-use claim.
        $db->Execute("UPDATE " . self::table()
            . " SET status = 'started', started_at = UTC_TIMESTAMP(), customer_ip = '"
            . zen_db_input(substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)) . "'"
            . " WHERE id = " . (int)$audit['id'] . " AND status = 'created'");
        if (method_exists($db, 'affectedRows') && (int)$db->affectedRows() !== 1) {
            return ['error' => 'This login link has already been used or revoked.'];
        }
        $audit['status'] = 'started';
        return ['audit' => $audit, 'customer' => $customer];
    }

    public static function endAudit(int $auditId, string $status, string $endReason): void
    {
        global $db;
        if ($auditId <= 0) return;
        self::ensureSchema();
        $status = in_array($status, ['ended', 'expired', 'revoked', 'failed'], true) ? $status : 'ended';
        $db->Execute("UPDATE " . self::table() . " SET status = '" . $status
            . "', ended_at = UTC_TIMESTAMP(), end_reason = '" . zen_db_input(substr($endReason, 0, 64)) . "'"
            . " WHERE id = " . $auditId . " AND status IN ('created', 'started')");
    }

    public static function auditList(int $limit = 50): array
    {
        global $db;
        self::ensureSchema();
        $limit = max(1, min(200, $limit));
        $r = $db->Execute("SELECT * FROM " . self::table()
            . " ORDER BY id DESC LIMIT " . $limit);
        $rows = [];
        foreach ($r as $row) $rows[] = $row;
        return $rows;
    }
}

// Legacy class alias for cross-plugin/template references (dual-read).
if (!class_exists('JnsLoginAsCustomerManager', false)) class_alias('ZenxLoginAsCustomerManager', 'JnsLoginAsCustomerManager');

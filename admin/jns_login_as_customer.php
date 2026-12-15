<?php
/** Customers > Login as Customer: secure launch, settings and audit log. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/JnsLoginAsCustomerManager.php';
JnsLoginAsCustomerManager::ensureSchema();

function jns_lac_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jns_lac_save($key, $value) {
    global $db;
    // Keep the key in whatever group the installer used (never assume 904).
    $groupId = 0;
    $existing = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    if (!$existing->EOF) $groupId = (int)$existing->fields['configuration_group_id'];
    if ($groupId <= 0) {
        $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Login as Customer' LIMIT 1");
        if (!$group->EOF) $groupId = (int)$group->fields['configuration_group_id'];
    }
    $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
        . " (configuration_title, configuration_key, configuration_value, configuration_description,"
        . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "','"
        . zen_db_input($key) . "','" . zen_db_input($value)
        . "','Managed on Customers > Login as Customer.'," . $groupId . ",10,NOW())"
        . " ON DUPLICATE KEY UPDATE configuration_value=VALUES(configuration_value), last_modified=NOW()");
}
function jns_lac_check_token() {
    global $messageStack;
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
    }
}

$admin = JnsLoginAsCustomerManager::currentAdmin();
$launch = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    jns_lac_check_token();
    if ($admin === null) {
        $messageStack->add_session('Your admin profile is not allowed to use Login as Customer.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
    }
    $action = (string)($_POST['jns_lac_action'] ?? '');
    if ($action === 'settings') {
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_ENABLED', !empty($_POST['enabled']) ? '1' : '0');
        $profiles = [];
        foreach (explode(',', (string)($_POST['allowed_profiles'] ?? '1')) as $part) {
            $id = (int)trim($part);
            if ($id > 0) $profiles[] = $id;
        }
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_ALLOWED_PROFILES',
            $profiles === [] ? '1' : implode(',', array_unique($profiles)));
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_TOKEN_MINUTES',
            (string)max(1, min(30, (int)($_POST['token_minutes'] ?? 5))));
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_SESSION_MINUTES',
            (string)max(5, min(480, (int)($_POST['session_minutes'] ?? 60))));
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_REQUIRE_REASON', !empty($_POST['require_reason']) ? '1' : '0');
        jns_lac_save('JNS_LOGIN_AS_CUSTOMER_BLOCK_SENSITIVE', !empty($_POST['block_sensitive']) ? '1' : '0');
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        $messageStack->add_session('Login as Customer settings saved.', 'success');
        zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
    } elseif ($action === 'revoke') {
        JnsLoginAsCustomerManager::endAudit((int)($_POST['audit_id'] ?? 0), 'revoked', 'admin_revoked');
        $messageStack->add_session('Login token revoked.', 'success');
        zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
    } elseif ($action === 'launch') {
        if (!JnsLoginAsCustomerManager::enabled()) {
            $messageStack->add_session('Login as Customer is disabled.', 'error');
            zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
        }
        $customer = JnsLoginAsCustomerManager::customer((int)($_POST['customers_id'] ?? 0));
        $block = JnsLoginAsCustomerManager::customerBlockReason($customer);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($block !== '') {
            $messageStack->add_session($block, 'error');
            zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER));
        }
        if (JnsLoginAsCustomerManager::requireReason() && $reason === '') {
            $messageStack->add_session('Enter a reason for the audit log.', 'error');
            zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER,
                'cID=' . (int)$customer['customers_id']));
        }
        if (empty($_POST['confirm'])) {
            $messageStack->add_session('Confirm that you understand this opens the customer account.', 'error');
            zen_redirect(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER,
                'cID=' . (int)$customer['customers_id']));
        }
        [$token, $auditId] = JnsLoginAsCustomerManager::createToken($admin, $customer, $reason);
        $launch = ['token' => $token, 'audit_id' => $auditId, 'customer' => $customer];
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$selectedId = (int)($_GET['cID'] ?? 0);
$selected = $selectedId > 0 ? JnsLoginAsCustomerManager::customer($selectedId) : null;
$customers = $admin !== null ? JnsLoginAsCustomerManager::searchCustomers($q, 25) : [];
$audit = $admin !== null ? JnsLoginAsCustomerManager::auditList(50) : [];
$token = jns_lac_e($_SESSION['securityToken'] ?? '');
$catalogUrl = rtrim((string)HTTP_SERVER, '/') . '/' . ltrim((string)DIR_WS_CATALOG, '/')
    . 'index.php?main_page=jns_login_as_customer';
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Login as Customer</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>Login as Customer</h1>
<p>Open the storefront as a customer for support or to place an order.
Only allow-listed admin profiles can launch. Each launch uses a one-time
token, is bannered and time-boxed on the storefront, and is audit-logged.</p>

<?php if ($admin === null) { ?>
<div class="alert alert-danger">Your admin profile is not allowed to use Login as Customer.
Allowed profile IDs: <?php echo jns_lac_e(implode(', ', JnsLoginAsCustomerManager::allowedProfileIds())); ?>.</div>
<?php } elseif ($launch !== null) { ?>
<div class="panel panel-success"><div class="panel-body">
<h2>Opening customer session…</h2>
<p>Audit #<?php echo (int)$launch['audit_id']; ?> for
<?php echo jns_lac_e(trim($launch['customer']['customers_firstname'] . ' ' . $launch['customer']['customers_lastname'])); ?>
&lt;<?php echo jns_lac_e($launch['customer']['customers_email_address']); ?>&gt;.
The one-time token expires in <?php echo JnsLoginAsCustomerManager::tokenMinutes(); ?> minutes.</p>
<form id="jns-lac-launch" method="post" target="_blank" rel="noopener"
 action="<?php echo jns_lac_e($catalogUrl); ?>">
<input type="hidden" name="token" value="<?php echo jns_lac_e($launch['token']); ?>">
<button type="submit" class="btn btn-primary">Open storefront as this customer</button>
</form>
<script>document.getElementById('jns-lac-launch').submit();</script>
<p style="margin-top:12px"><a href="<?php echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>">&larr; Back to Login as Customer</a></p>
</div></div>
<?php } else { ?>

<?php if ($selected !== null) { $block = JnsLoginAsCustomerManager::customerBlockReason($selected); ?>
<div class="panel panel-primary"><div class="panel-body">
<h2>Login as <?php echo jns_lac_e(trim($selected['customers_firstname'] . ' ' . $selected['customers_lastname'])); ?></h2>
<p><?php echo jns_lac_e($selected['customers_email_address']); ?> · Customer #<?php echo (int)$selected['customers_id']; ?></p>
<?php if ($block !== '') { ?><div class="alert alert-warning"><?php echo jns_lac_e($block); ?></div><?php } else { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="jns_lac_action" value="launch">
<input type="hidden" name="customers_id" value="<?php echo (int)$selected['customers_id']; ?>">
<div class="form-group"><label for="reason">Reason (audit log<?php echo JnsLoginAsCustomerManager::requireReason() ? ', required' : ''; ?>)</label>
<input type="text" class="form-control" id="reason" name="reason" maxlength="255" style="max-width:640px"
 value="Customer support / place order"<?php echo JnsLoginAsCustomerManager::requireReason() ? ' required' : ''; ?>></div>
<label style="display:block;margin:12px 0"><input type="checkbox" name="confirm" value="1" required>
 I understand this opens the customer's account in a new tab and is audit-logged.</label>
<button type="submit" class="btn btn-primary"<?php echo JnsLoginAsCustomerManager::enabled() ? '' : ' disabled'; ?>>
Login as this customer</button>
<?php if (!JnsLoginAsCustomerManager::enabled()) { ?> <span class="text-danger">Module is disabled in settings below.</span><?php } ?>
</form>
<?php } ?>
</div></div>
<?php } ?>

<div class="panel panel-default"><div class="panel-body">
<h2>Find a customer</h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>" class="form-inline">
<input type="hidden" name="cmd" value="<?php echo jns_lac_e(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>">
<input type="text" class="form-control" name="q" value="<?php echo jns_lac_e($q); ?>"
 placeholder="Name, email, or customer ID" style="min-width:320px">
<button type="submit" class="btn btn-default">Search</button>
</form>
<table class="table table-striped" style="margin-top:16px">
<thead><tr><th>ID</th><th>Customer</th><th>Email</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($customers as $c) { $block = JnsLoginAsCustomerManager::customerBlockReason($c); ?>
<tr><td><?php echo (int)$c['customers_id']; ?></td>
<td><?php echo jns_lac_e(trim($c['customers_firstname'] . ' ' . $c['customers_lastname'])); ?></td>
<td><?php echo jns_lac_e($c['customers_email_address']); ?></td>
<td><?php echo $block === '' ? 'OK' : jns_lac_e($block); ?></td>
<td><?php if ($block === '') { ?><a class="btn btn-primary btn-xs" href="<?php
 echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER, 'cID=' . (int)$c['customers_id']); ?>">Login as Customer</a><?php } ?></td></tr>
<?php } ?>
</tbody></table>
</div></div>

<div class="panel panel-default"><div class="panel-body">
<h2>Settings</h2>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="jns_lac_action" value="settings">
<label style="display:block"><input type="checkbox" name="enabled" value="1"<?php echo JnsLoginAsCustomerManager::enabled() ? ' checked' : ''; ?>> Enable Login as Customer</label>
<label style="display:block"><input type="checkbox" name="require_reason" value="1"<?php echo JnsLoginAsCustomerManager::requireReason() ? ' checked' : ''; ?>> Require a reason</label>
<label style="display:block"><input type="checkbox" name="block_sensitive" value="1"<?php echo JnsLoginAsCustomerManager::blockSensitive() ? ' checked' : ''; ?>> Block password/account-detail changes while impersonating</label>
<div class="form-group"><label>Allowed admin profile IDs (comma list)</label>
<input type="text" class="form-control" name="allowed_profiles" style="max-width:220px"
 value="<?php echo jns_lac_e(implode(',', JnsLoginAsCustomerManager::allowedProfileIds())); ?>"></div>
<div class="form-group"><label>One-time token lifetime (minutes)</label>
<input type="number" class="form-control" name="token_minutes" min="1" max="30" style="max-width:140px"
 value="<?php echo JnsLoginAsCustomerManager::tokenMinutes(); ?>"></div>
<div class="form-group"><label>Customer session limit (minutes)</label>
<input type="number" class="form-control" name="session_minutes" min="5" max="480" style="max-width:140px"
 value="<?php echo JnsLoginAsCustomerManager::sessionMinutes(); ?>"></div>
<button type="submit" class="btn btn-primary">Save Settings</button>
</form>
<p class="help-block" style="margin-top:12px">Core EMP settings are separate: the core
admin-password-as-customer-password path is governed by EMP_LOGIN_ADMIN_ID /
EMP_LOGIN_ADMIN_PROFILE_ID. Disable those if this module should be the only path.</p>
</div></div>

<h2>Audit log</h2>
<?php if ($audit === []) { ?><p>No Login as Customer sessions yet.</p><?php } else { ?>
<table class="table table-striped">
<thead><tr><th>#</th><th>Status</th><th>Admin</th><th>Customer</th><th>Reason</th>
<th>Created</th><th>Started</th><th>Ended</th><th>IPs</th><th></th></tr></thead>
<tbody>
<?php foreach ($audit as $row) { ?>
<tr><td><?php echo (int)$row['id']; ?></td><td><?php echo jns_lac_e($row['status']); ?></td>
<td><?php echo jns_lac_e($row['admin_name']); ?> (#<?php echo (int)$row['admin_id']; ?>)</td>
<td><?php echo jns_lac_e($row['customer_email']); ?> (#<?php echo (int)$row['customers_id']; ?>)</td>
<td><?php echo jns_lac_e($row['reason']); ?></td>
<td><?php echo jns_lac_e($row['created_at']); ?></td>
<td><?php echo jns_lac_e($row['started_at'] ?? '—'); ?></td>
<td><?php echo jns_lac_e($row['ended_at'] ?? '—'); ?><?php echo $row['end_reason'] !== '' ? '<br>' . jns_lac_e($row['end_reason']) : ''; ?></td>
<td><?php echo jns_lac_e($row['admin_ip']); ?><?php echo $row['customer_ip'] !== '' ? '<br>' . jns_lac_e($row['customer_ip']) : ''; ?></td>
<td><?php if ($row['status'] === 'created') { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="jns_lac_action" value="revoke">
<input type="hidden" name="audit_id" value="<?php echo (int)$row['id']; ?>">
<button type="submit" class="btn btn-warning btn-xs">Revoke</button></form>
<?php } ?></td></tr>
<?php } ?>
</tbody></table>
<?php } ?>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>

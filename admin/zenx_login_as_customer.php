<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Customers > Login as Customer: secure launch, settings and audit log. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxLoginAsCustomerManager.php';
ZenxLoginAsCustomerManager::ensureSchema();

function zenx_lac_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function zenx_lac_save($key, $value) {
    global $db;
    $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
        . " (configuration_title, configuration_key, configuration_value, configuration_description,"
        . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "','"
        . zen_db_input($key) . "','" . zen_db_input($value)
        . "','Managed on Customers > Login as Customer.',904,10,NOW())"
        . " ON DUPLICATE KEY UPDATE configuration_value=VALUES(configuration_value), last_modified=NOW()");
}
function zenx_lac_check_token() {
    global $messageStack;
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER));
    }
}

$admin = ZenxLoginAsCustomerManager::currentAdmin();
$launch = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    zenx_lac_check_token();
    if ($admin === null) {
        $messageStack->add_session('Your admin profile is not allowed to use Login as Customer.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER));
    }
    $action = (string)($_POST['zenx_lac_action'] ?? '');
    if ($action === 'settings') {
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_ENABLED', !empty($_POST['enabled']) ? '1' : '0');
        $profiles = [];
        foreach (explode(',', (string)($_POST['allowed_profiles'] ?? '1')) as $part) {
            $id = (int)trim($part);
            if ($id > 0) $profiles[] = $id;
        }
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_ALLOWED_PROFILES',
            $profiles === [] ? '1' : implode(',', array_unique($profiles)));
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_TOKEN_MINUTES',
            (string)max(1, min(30, (int)($_POST['token_minutes'] ?? 5))));
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_SESSION_MINUTES',
            (string)max(5, min(480, (int)($_POST['session_minutes'] ?? 60))));
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_REQUIRE_REASON', !empty($_POST['require_reason']) ? '1' : '0');
        zenx_lac_save('JNS_LOGIN_AS_CUSTOMER_BLOCK_SENSITIVE', !empty($_POST['block_sensitive']) ? '1' : '0');
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        $messageStack->add_session('Login as Customer settings saved.', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER) . '#settings');
    } elseif ($action === 'revoke') {
        ZenxLoginAsCustomerManager::endAudit((int)($_POST['audit_id'] ?? 0), 'revoked', 'admin_revoked');
        $messageStack->add_session('Login token revoked.', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER) . '#audit-log');
    } elseif ($action === 'launch') {
        if (!ZenxLoginAsCustomerManager::enabled()) {
            $messageStack->add_session('Login as Customer is disabled.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER));
        }
        $customer = ZenxLoginAsCustomerManager::customer((int)($_POST['customers_id'] ?? 0));
        $block = ZenxLoginAsCustomerManager::customerBlockReason($customer);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($block !== '') {
            $messageStack->add_session($block, 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER));
        }
        if (ZenxLoginAsCustomerManager::requireReason() && $reason === '') {
            $messageStack->add_session('Enter a reason for the audit log.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER,
                'cID=' . (int)$customer['customers_id']));
        }
        if (empty($_POST['confirm'])) {
            $messageStack->add_session('Confirm that you understand this opens the customer account.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER,
                'cID=' . (int)$customer['customers_id']));
        }
        [$token, $auditId] = ZenxLoginAsCustomerManager::createToken($admin, $customer, $reason);
        $launch = ['token' => $token, 'audit_id' => $auditId, 'customer' => $customer];
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$selectedId = (int)($_GET['cID'] ?? 0);
$selected = $selectedId > 0 ? ZenxLoginAsCustomerManager::customer($selectedId) : null;
$customers = $admin !== null ? ZenxLoginAsCustomerManager::searchCustomers($q, 25) : [];
$audit = $admin !== null ? ZenxLoginAsCustomerManager::auditList(50) : [];
$token = zenx_lac_e($_SESSION['securityToken'] ?? '');
$catalogUrl = rtrim((string)HTTP_SERVER, '/') . '/' . ltrim((string)DIR_WS_CATALOG, '/')
    . 'index.php?main_page=zenx_login_as_customer';
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Login as Customer</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-lac-tabs{position:sticky;top:0;z-index:30;display:flex;flex-wrap:wrap;gap:6px;padding:10px 0;margin:14px 0;background:inherit}
.zenx-lac-tab{appearance:none;border:1px solid #337ab7;background:#fff;color:#23527c;border-radius:999px;padding:8px 18px;font-weight:600;cursor:pointer}
.zenx-lac-tab:hover{background:#eaf2fb}.zenx-lac-tab.active{background:#337ab7;color:#fff}
.zenx-lac-pane{display:none}.zenx-lac-pane.active{display:block}
.zenx-lac-toolbar{position:sticky;top:52px;z-index:25;display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px;border:1px solid #ddd;border-radius:8px;margin-bottom:14px;background:#f7f7f7}
.zenx-lac-row{display:grid;grid-template-columns:minmax(220px,1fr) minmax(240px,1.4fr);gap:8px 24px;align-items:center;padding:12px 0;border-bottom:1px solid #e5e5e5}
.zenx-lac-row label{margin:0}.zenx-lac-help{display:block;font-weight:400;color:#666;margin-top:3px}
.zenx-lac-section{border:1px solid #ddd;border-radius:8px;padding:6px 18px 14px;margin-bottom:16px}
.zenx-lac-section>summary{cursor:pointer;font-size:18px;font-weight:600;padding:12px 0}
.zenx-lac-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:12px;align-items:center;padding:12px 0;background:inherit}
.zenx-lac-unsaved{display:none;color:#8a6d3b;font-weight:600}.zenx-lac-unsaved.show{display:inline}
.zenx-lac-badge{display:inline-block;border-radius:999px;padding:2px 10px;font-weight:600;background:#eaf2fb;color:#23527c}
.zenx-lac-badge.ok{background:#dff0d8;color:#2d662d}.zenx-lac-badge.bad{background:#f2dede;color:#8b2e2e}
@media(max-width:700px){.zenx-lac-row{grid-template-columns:1fr}}
@media(prefers-color-scheme:dark){
 .zenx-lac-tab{background:#2b3440;color:#cfe3f7;border-color:#5b8dc0}.zenx-lac-tab:hover{background:#364454}.zenx-lac-tab.active{background:#2f6fb3;color:#fff}
 .zenx-lac-toolbar{background:#232b35;border-color:#44515f}.zenx-lac-section{border-color:#44515f}.zenx-lac-row{border-color:#3a4653}.zenx-lac-help{color:#aeb9c4}
 .zenx-lac-badge{background:#2b3440;color:#cfe3f7}.zenx-lac-badge.ok{background:#24402a;color:#b7e1b7}.zenx-lac-badge.bad{background:#4a2b2b;color:#f0c0c0}.zenx-lac-unsaved{color:#f0c36d}
}
html[data-theme="dark"] .zenx-lac-tab,body.dark .zenx-lac-tab{background:#2b3440;color:#cfe3f7;border-color:#5b8dc0}
html[data-theme="dark"] .zenx-lac-tab.active,body.dark .zenx-lac-tab.active{background:#2f6fb3;color:#fff}
html[data-theme="dark"] .zenx-lac-toolbar,body.dark .zenx-lac-toolbar{background:#232b35;border-color:#44515f}
html[data-theme="dark"] .zenx-lac-section,body.dark .zenx-lac-section{border-color:#44515f}
html[data-theme="dark"] .zenx-lac-row,body.dark .zenx-lac-row{border-color:#3a4653}
html[data-theme="dark"] .zenx-lac-help,body.dark .zenx-lac-help{color:#aeb9c4}
</style>

</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>zenX Login as Customer</h1>
<p>Open the storefront as a customer for support or to place an order.
Only allow-listed admin profiles can launch. Each launch uses a one-time
token, is bannered and time-boxed on the storefront, and is audit-logged.</p>

<?php if ($admin === null) { ?>
<div class="alert alert-danger">Your admin profile is not allowed to use Login as Customer.
Allowed profile IDs: <?php echo zenx_lac_e(implode(', ', ZenxLoginAsCustomerManager::allowedProfileIds())); ?>.</div>
<?php } elseif ($launch !== null) { ?>
<div class="panel panel-success"><div class="panel-body">
<h2>Opening customer session…</h2>
<p>Audit #<?php echo (int)$launch['audit_id']; ?> for
<?php echo zenx_lac_e(trim($launch['customer']['customers_firstname'] . ' ' . $launch['customer']['customers_lastname'])); ?>
&lt;<?php echo zenx_lac_e($launch['customer']['customers_email_address']); ?>&gt;.
The one-time token expires in <?php echo ZenxLoginAsCustomerManager::tokenMinutes(); ?> minutes.</p>
<form id="zenx-lac-launch" method="post" target="_blank" rel="noopener"
 action="<?php echo zenx_lac_e($catalogUrl); ?>">
<input type="hidden" name="token" value="<?php echo zenx_lac_e($launch['token']); ?>">
<button type="submit" class="btn btn-primary">Open storefront as this customer</button>
</form>
<script>document.getElementById('zenx-lac-launch').submit();</script>
<p style="margin-top:12px"><a href="<?php echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>">&larr; Back to Login as Customer</a></p>
</div></div>
<?php } else { ?>
<nav class="zenx-lac-tabs" role="tablist" aria-label="Login as Customer sections">
<button type="button" class="zenx-lac-tab" role="tab" data-lac-tab="launch">Launch</button>
<button type="button" class="zenx-lac-tab" role="tab" data-lac-tab="settings">Settings</button>
<button type="button" class="zenx-lac-tab" role="tab" data-lac-tab="audit-log">Audit Log</button>
</nav>
<section class="zenx-lac-pane" id="launch" role="tabpanel">

<?php if ($selected !== null) { $block = ZenxLoginAsCustomerManager::customerBlockReason($selected); ?>
<div class="panel panel-primary"><div class="panel-body">
<h2>Login as <?php echo zenx_lac_e(trim($selected['customers_firstname'] . ' ' . $selected['customers_lastname'])); ?></h2>
<p><?php echo zenx_lac_e($selected['customers_email_address']); ?> · Customer #<?php echo (int)$selected['customers_id']; ?></p>
<?php if ($block !== '') { ?><div class="alert alert-warning"><?php echo zenx_lac_e($block); ?></div><?php } else { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="zenx_lac_action" value="launch">
<input type="hidden" name="customers_id" value="<?php echo (int)$selected['customers_id']; ?>">
<div class="form-group"><label for="reason">Reason (audit log<?php echo ZenxLoginAsCustomerManager::requireReason() ? ', required' : ''; ?>)</label>
<input type="text" class="form-control" id="reason" name="reason" maxlength="255" style="max-width:640px"
 value="Customer support / place order"<?php echo ZenxLoginAsCustomerManager::requireReason() ? ' required' : ''; ?>></div>
<label style="display:block;margin:12px 0"><input type="checkbox" name="confirm" value="1" required>
 I understand this opens the customer's account in a new tab and is audit-logged.</label>
<button type="submit" class="btn btn-primary"<?php echo ZenxLoginAsCustomerManager::enabled() ? '' : ' disabled'; ?>>
Login as this customer</button>
<?php if (!ZenxLoginAsCustomerManager::enabled()) { ?> <span class="text-danger">Module is disabled in settings below.</span><?php } ?>
</form>
<?php } ?>
</div></div>
<?php } ?>

<div class="panel panel-default"><div class="panel-body">
<h2>Find a customer</h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>" class="form-inline">
<input type="hidden" name="cmd" value="<?php echo zenx_lac_e(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>">
<input type="text" class="form-control" name="q" value="<?php echo zenx_lac_e($q); ?>"
 placeholder="Name, email, or customer ID" style="min-width:320px">
<button type="submit" class="btn btn-default">Search</button>
</form>
<table class="table table-striped" style="margin-top:16px">
<thead><tr><th>ID</th><th>Customer</th><th>Email</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($customers as $c) { $block = ZenxLoginAsCustomerManager::customerBlockReason($c); ?>
<tr><td><?php echo (int)$c['customers_id']; ?></td>
<td><?php echo zenx_lac_e(trim($c['customers_firstname'] . ' ' . $c['customers_lastname'])); ?></td>
<td><?php echo zenx_lac_e($c['customers_email_address']); ?></td>
<td><?php echo $block === '' ? '<span class="zenx-lac-badge ok">OK</span>' : '<span class="zenx-lac-badge bad">' . zenx_lac_e($block) . '</span>'; ?></td>
<td><?php if ($block === '') { ?><a class="btn btn-primary btn-xs" href="<?php
 echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER, 'cID=' . (int)$c['customers_id']); ?>">Login as Customer</a><?php } ?></td></tr>
<?php } ?>
</tbody></table>
</div></div>

</section>
<section class="zenx-lac-pane" id="settings" role="tabpanel">
<div class="zenx-lac-toolbar"><input type="search" class="form-control" id="zenx-lac-settings-search" placeholder="Search settings" style="max-width:320px"><button type="button" class="btn btn-default" id="zenx-lac-expand">Expand all</button><button type="button" class="btn btn-default" id="zenx-lac-collapse">Collapse all</button></div>
<h2>Settings</h2>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="zenx_lac_action" value="settings">
<details class="zenx-lac-section" open><summary>Access</summary>
<div class="zenx-lac-row" data-search="enable login as customer"><label>Enable Login as Customer<span class="zenx-lac-help">Allow allow-listed admins to launch customer sessions.</span></label><div><input type="checkbox" name="enabled" value="1"<?php echo ZenxLoginAsCustomerManager::enabled() ? ' checked' : ''; ?>></div></div>
<div class="zenx-lac-row" data-search="allowed admin profile ids"><label>Allowed admin profile IDs<span class="zenx-lac-help">Comma list. Granting the admin page alone is not enough.</span></label><div><input type="text" class="form-control" name="allowed_profiles" style="max-width:220px" value="<?php echo zenx_lac_e(implode(',', ZenxLoginAsCustomerManager::allowedProfileIds())); ?>"></div></div>
</details>
<details class="zenx-lac-section" open><summary>Session</summary>
<div class="zenx-lac-row" data-search="require reason audit"><label>Require a reason<span class="zenx-lac-help">Reason is stored in the audit log.</span></label><div><input type="checkbox" name="require_reason" value="1"<?php echo ZenxLoginAsCustomerManager::requireReason() ? ' checked' : ''; ?>></div></div>
<div class="zenx-lac-row" data-search="block password account detail changes"><label>Block sensitive changes<span class="zenx-lac-help">Block password/account-detail changes while impersonating.</span></label><div><input type="checkbox" name="block_sensitive" value="1"<?php echo ZenxLoginAsCustomerManager::blockSensitive() ? ' checked' : ''; ?>></div></div>
<div class="zenx-lac-row" data-search="one-time token lifetime minutes"><label>One-time token lifetime (minutes)<span class="zenx-lac-help">How long the launch token stays valid.</span></label><div><input type="number" class="form-control" name="token_minutes" min="1" max="30" style="max-width:140px" value="<?php echo ZenxLoginAsCustomerManager::tokenMinutes(); ?>"></div></div>
<div class="zenx-lac-row" data-search="customer session limit minutes"><label>Customer session limit (minutes)<span class="zenx-lac-help">Storefront session is bannered and time-boxed.</span></label><div><input type="number" class="form-control" name="session_minutes" min="5" max="480" style="max-width:140px" value="<?php echo ZenxLoginAsCustomerManager::sessionMinutes(); ?>"></div></div></details>
<div class="zenx-lac-savebar"><button type="submit" class="btn btn-primary">Save Settings</button><span class="zenx-lac-unsaved" id="zenx-lac-unsaved">Unsaved changes</span></div>
</form>
<p class="help-block" style="margin-top:12px">Core EMP settings are separate: the core
admin-password-as-customer-password path is governed by EMP_LOGIN_ADMIN_ID /
EMP_LOGIN_ADMIN_PROFILE_ID. Disable those if this module should be the only path.</p>
</section>

<section class="zenx-lac-pane" id="audit-log" role="tabpanel">
<div class="zenx-lac-toolbar"><input type="search" class="form-control" id="zenx-lac-audit-search" placeholder="Search audit log" style="max-width:320px"><span class="zenx-lac-badge"><?php echo count($audit); ?> shown</span></div>
<h2>Audit log</h2>
<?php if ($audit === []) { ?><p>No Login as Customer sessions yet.</p><?php } else { ?>
<table class="table table-striped">
<thead><tr><th>#</th><th>Status</th><th>Admin</th><th>Customer</th><th>Reason</th>
<th>Created</th><th>Started</th><th>Ended</th><th>IPs</th><th></th></tr></thead>
<tbody>
<?php foreach ($audit as $row) { ?>
<tr class="zenx-lac-audit-row"><td><?php echo (int)$row['id']; ?></td><td><span class="zenx-lac-badge"><?php echo zenx_lac_e($row['status']); ?></span></td>
<td><?php echo zenx_lac_e($row['admin_name']); ?> (#<?php echo (int)$row['admin_id']; ?>)</td>
<td><?php echo zenx_lac_e($row['customer_email']); ?> (#<?php echo (int)$row['customers_id']; ?>)</td>
<td><?php echo zenx_lac_e($row['reason']); ?></td>
<td><?php echo zenx_lac_e($row['created_at']); ?></td>
<td><?php echo zenx_lac_e($row['started_at'] ?? '—'); ?></td>
<td><?php echo zenx_lac_e($row['ended_at'] ?? '—'); ?><?php echo $row['end_reason'] !== '' ? '<br>' . zenx_lac_e($row['end_reason']) : ''; ?></td>
<td><?php echo zenx_lac_e($row['admin_ip']); ?><?php echo $row['customer_ip'] !== '' ? '<br>' . zenx_lac_e($row['customer_ip']) : ''; ?></td>
<td><?php if ($row['status'] === 'created') { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER); ?>">
<input type="hidden" name="securityToken" value="<?php echo $token; ?>">
<input type="hidden" name="zenx_lac_action" value="revoke">
<input type="hidden" name="audit_id" value="<?php echo (int)$row['id']; ?>">
<button type="submit" class="btn btn-warning btn-xs">Revoke</button></form>
<?php } ?></td></tr>
<?php } ?>
</tbody></table>
<?php } ?>
</section>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
<script>
(function(){
 var tabs=[].slice.call(document.querySelectorAll('.zenx-lac-tab'));
 var panes=[].slice.call(document.querySelectorAll('.zenx-lac-pane'));
 function show(id){ if(!document.getElementById(id)) id='launch';
  tabs.forEach(function(t){var on=t.getAttribute('data-lac-tab')===id;t.classList.toggle('active',on);t.setAttribute('aria-selected',on?'true':'false');});
  panes.forEach(function(p){p.classList.toggle('active',p.id===id);});
  if(location.hash!=='#'+id) history.replaceState(null,'','#'+id);
 }
 tabs.forEach(function(t){t.addEventListener('click',function(){show(t.getAttribute('data-lac-tab'));});});
 show((location.hash||'#launch').slice(1));
 window.addEventListener('hashchange',function(){show((location.hash||'#launch').slice(1));});
 var ss=document.getElementById('zenx-lac-settings-search');
 if(ss) ss.addEventListener('input',function(){var q=ss.value.toLowerCase();
  document.querySelectorAll('.zenx-lac-row[data-search]').forEach(function(r){r.style.display=r.getAttribute('data-search').indexOf(q)>-1?'':'none';});
  document.querySelectorAll('.zenx-lac-section').forEach(function(d){if(q)d.open=true;});
 });
 var ex=document.getElementById('zenx-lac-expand'),co=document.getElementById('zenx-lac-collapse');
 if(ex)ex.addEventListener('click',function(){document.querySelectorAll('.zenx-lac-section').forEach(function(d){d.open=true;});});
 if(co)co.addEventListener('click',function(){document.querySelectorAll('.zenx-lac-section').forEach(function(d){d.open=false;});});
 var form=document.querySelector('#settings form'),warn=document.getElementById('zenx-lac-unsaved');
 if(form&&warn){form.addEventListener('input',function(){warn.classList.add('show');});
  form.addEventListener('submit',function(){warn.classList.remove('show');});
  window.addEventListener('beforeunload',function(e){if(warn.classList.contains('show')){e.preventDefault();e.returnValue='';}});}
 var as=document.getElementById('zenx-lac-audit-search');
 if(as)as.addEventListener('input',function(){var q=as.value.toLowerCase();
  document.querySelectorAll('.zenx-lac-audit-row').forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(q)>-1?'':'none';});});
})();
</script>
</body>
</html>

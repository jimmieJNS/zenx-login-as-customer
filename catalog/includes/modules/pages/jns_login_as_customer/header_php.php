<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Login as Customer catalog endpoint: POST redeem / POST end only. */
$zco_notifier->notify('NOTIFY_HEADER_START_ZENX_LOGIN_AS_CUSTOMER');
require DIR_WS_MODULES . zen_get_module_directory('require_languages.php');
$breadcrumb->add(NAVBAR_TITLE);
require_once dirname(__DIR__, 3) . '/classes/ZenxLoginAsCustomerManager.php';

$zenxLoginError = TEXT_ZENX_LOGIN_AS_CUSTOMER_INVALID;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'end') {
    $data = $_SESSION['zenx_login_as_customer'] ?? ($_SESSION['jns_login_as_customer'] ?? null); // legacy session key dual-read
    if (is_array($data) && !empty($data['exit_token'])
        && hash_equals((string)$data['exit_token'], (string)($_POST['exit_token'] ?? ''))) {
        ZenxLoginAsCustomerManager::endAudit((int)$data['audit_id'], 'ended', 'admin_exit');
        zen_session_destroy();
        zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
    }
    $zenxLoginError = 'Exit token mismatch. Use Log Off to end this session.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    $result = ZenxLoginAsCustomerManager::redeem((string)$_POST['token']);
    if (isset($result['error'])) {
        $zenxLoginError = (string)$result['error'];
    } else {
        $audit = $result['audit'];
        $customerRow = $result['customer'];
        $customersId = (int)$customerRow['customers_id'];

        unset($_SESSION['billto'], $_SESSION['sendto'],
            $_SESSION['customer_default_address_id'], $_SESSION['cart_address_id'],
            $_SESSION['customer_guest_id'], $_SESSION['zenx_login_as_customer'], $_SESSION['jns_login_as_customer']);
        $_SESSION['cart'] = new shoppingCart();
        $customer = new Customer();
        $customer->login($customersId, true);
        if (defined('SESSION_RECREATE') && SESSION_RECREATE === 'True' && session_status() === PHP_SESSION_ACTIVE) {
            zen_session_recreate();
        }
        $expiresAt = time() + ZenxLoginAsCustomerManager::sessionMinutes() * 60;
        $_SESSION['zenx_login_as_customer'] = [
            'audit_id' => (int)$audit['id'],
            'admin_id' => (int)$audit['admin_id'],
            'admin_name' => (string)$audit['admin_name'],
            'customers_id' => $customersId,
            'customer_name' => trim((string)$customerRow['customers_firstname'] . ' '
                . (string)$customerRow['customers_lastname']),
            'customer_email' => (string)$customerRow['customers_email_address'],
            'started_at' => time(),
            'expires_at' => $expiresAt,
            'exit_token' => bin2hex(random_bytes(32)),
        ];
        // Core order attribution compatibility.
        $_SESSION['emp_admin_login'] = true;
        $_SESSION['emp_admin_id'] = (int)$audit['admin_id'];
        $_SESSION['emp_customer_email_address'] = (string)$customerRow['customers_email_address'];
        $zco_notifier->notify('NOTIFY_LOGIN_SUCCESS');
        $messageStack->add_session(
            'Admin Login as Customer session started. It expires at ' . date('g:i A', $expiresAt) . '.',
            'warning'
        );
        zen_redirect(zen_href_link(FILENAME_ACCOUNT, '', 'SSL'));
    }
}
$zco_notifier->notify('NOTIFY_HEADER_END_ZENX_LOGIN_AS_CUSTOMER');

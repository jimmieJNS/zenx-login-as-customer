<?php
/** zenX Login as Customer catalog endpoint: POST redeem / POST end only. */
$zco_notifier->notify('NOTIFY_HEADER_START_JNS_LOGIN_AS_CUSTOMER');
require DIR_WS_MODULES . zen_get_module_directory('require_languages.php');
$breadcrumb->add(NAVBAR_TITLE);
require_once DIR_FS_CATALOG . 'zc_plugins/JnsLoginAsCustomer/v1.0.0/catalog/includes/classes/JnsLoginAsCustomerManager.php';

$jnsLoginError = TEXT_JNS_LOGIN_AS_CUSTOMER_INVALID;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'end') {
    $data = $_SESSION['jns_login_as_customer'] ?? null;
    if (is_array($data) && !empty($data['exit_token'])
        && hash_equals((string)$data['exit_token'], (string)($_POST['exit_token'] ?? ''))) {
        JnsLoginAsCustomerManager::endAudit((int)$data['audit_id'], 'ended', 'admin_exit');
        zen_session_destroy();
        zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
    }
    $jnsLoginError = 'Exit token mismatch. Use Log Off to end this session.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    $result = JnsLoginAsCustomerManager::redeem((string)$_POST['token']);
    if (isset($result['error'])) {
        $jnsLoginError = (string)$result['error'];
    } else {
        $audit = $result['audit'];
        $customerRow = $result['customer'];
        $customersId = (int)$customerRow['customers_id'];

        unset($_SESSION['billto'], $_SESSION['sendto'],
            $_SESSION['customer_default_address_id'], $_SESSION['cart_address_id'],
            $_SESSION['customer_guest_id'], $_SESSION['jns_login_as_customer']);
        $_SESSION['cart'] = new shoppingCart();
        $customer = new Customer();
        $customer->login($customersId, true);
        if (defined('SESSION_RECREATE') && SESSION_RECREATE === 'True') {
            zen_session_recreate();
        }
        $expiresAt = time() + JnsLoginAsCustomerManager::sessionMinutes() * 60;
        $_SESSION['jns_login_as_customer'] = [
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
$zco_notifier->notify('NOTIFY_HEADER_END_JNS_LOGIN_AS_CUSTOMER');

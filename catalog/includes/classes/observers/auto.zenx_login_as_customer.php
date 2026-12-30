<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** Banner, expiry and sensitive-page guard for zenX Login as Customer sessions. */
class zcObserverZenxLoginAsCustomer extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_HTML_HEAD_START',
            'NOTIFY_FOOTER_END',
            'NOTIFY_HEADER_START_ACCOUNT_PASSWORD',
            'NOTIFY_HEADER_START_ACCOUNT_EDIT',
        ]);
        $this->checkExpiry();
    }

    private function impersonation(): ?array
    {
        $data = $_SESSION['zenx_login_as_customer'] ?? ($_SESSION['jns_login_as_customer'] ?? null); // legacy session key dual-read
        return is_array($data) && !empty($data['audit_id']) ? $data : null;
    }

    private function checkExpiry(): void
    {
        $data = $this->impersonation();
        if ($data === null) return;
        if (in_array((string)($_GET['main_page'] ?? ''), [FILENAME_ZENX_LOGIN_AS_CUSTOMER, 'jns_login_as_customer'], true)) return; // legacy page dual-read
        if ((int)($data['expires_at'] ?? 0) > time()) return;
        require_once dirname(__DIR__) . '/ZenxLoginAsCustomerManager.php';
        ZenxLoginAsCustomerManager::endAudit((int)$data['audit_id'], 'expired', 'session_expired');
        if (function_exists('zen_session_destroy')) zen_session_destroy();
        if (function_exists('zen_redirect') && function_exists('zen_href_link')) {
            zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
        }
    }

    public function updateNotifyHeaderStartAccountPassword(&$class, $eventID, $paramsArray = null)
    {
        $this->blockSensitive();
    }

    public function updateNotifyHeaderStartAccountEdit(&$class, $eventID, $paramsArray = null)
    {
        $this->blockSensitive();
    }

    private function blockSensitive(): void
    {
        global $messageStack;
        if ($this->impersonation() === null) return;
        require_once dirname(__DIR__) . '/ZenxLoginAsCustomerManager.php';
        if (!ZenxLoginAsCustomerManager::blockSensitive()) return;
        $messageStack->add_session(
            'Password and account-detail changes are blocked during an admin Login as Customer session.',
            'warning'
        );
        zen_redirect(zen_href_link(FILENAME_ACCOUNT, '', 'SSL'));
    }

    public function updateNotifyHtmlHeadStart(&$class, $eventID, $paramsArray = null)
    {
        // The plugin banner (footer) already identifies the session, so drop
        // Zen Cart core's duplicate "Currently shopping for ..." header
        // message (added by init_customer_auth when emp_admin_id is set for
        // order attribution). Only when our banner will show.
        global $messageStack;
        $data = $this->impersonation();
        $isCoreEmp = $data === null && !empty($_SESSION['emp_admin_login']) && !empty($_SESSION['customer_id']);
        if (($data === null && !$isCoreEmp) || !isset($messageStack) || !is_array($messageStack->messages ?? null)) return;
        $needle = defined('EMP_SHOPPING_FOR_MESSAGE')
            ? trim((string)strstr((string)EMP_SHOPPING_FOR_MESSAGE, '%', true))
            : 'Currently shopping for';
        if ($needle === '') $needle = 'Currently shopping for';
        $messageStack->messages = array_values(array_filter(
            $messageStack->messages,
            static fn($m) => !(($m['class'] ?? '') === 'header' && str_contains((string)($m['text'] ?? ''), $needle))
        ));
    }

    public function updateNotifyFooterEnd(&$class, $eventID, $paramsArray = null)
    {
        $data = $this->impersonation();
        $isCoreEmp = $data === null && !empty($_SESSION['emp_admin_login']) && !empty($_SESSION['customer_id']);
        if ($data === null && !$isCoreEmp) return;

        if ($data !== null) {
            $label = 'Admin session: viewing the store as '
                . (string)($data['customer_name'] ?? '') . ' <' . (string)($data['customer_email'] ?? '') . '>'
                . ' · admin ' . (string)($data['admin_name'] ?? '')
                . ' · expires ' . date('g:i A', (int)($data['expires_at'] ?? time()));
            $action = zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER, '', 'SSL');
            $exit = '<form method="post" action="' . $action
                . '" style="display:inline;margin-left:12px">'
                . '<input type="hidden" name="action" value="end">'
                . '<input type="hidden" name="securityToken" value="'
                . htmlspecialchars((string)($_SESSION['securityToken'] ?? ''), ENT_QUOTES, 'UTF-8') . '">'
                . '<input type="hidden" name="exit_token" value="'
                . htmlspecialchars((string)($data['exit_token'] ?? ''), ENT_QUOTES, 'UTF-8') . '">'
                . '<button type="submit" style="background:#fff;color:#7a1f1f;border:0;border-radius:4px;'
                . 'padding:4px 10px;font-weight:700;cursor:pointer">Exit customer session</button></form>';
        } else {
            $label = 'Admin Place Order session (core EMP login)';
            $exit = '<a href="' . zen_href_link(FILENAME_LOGOFF, '', 'SSL')
                . '" style="display:inline-block;margin-left:12px;background:#fff;color:#7a1f1f;'
                . 'border-radius:4px;padding:4px 10px;font-weight:700;text-decoration:none">Exit customer session</a>';
        }
        $html = '<div id="zenx-login-as-customer-banner" role="alert" style="position:sticky;top:0;z-index:2000;'
            . 'background:#7a1f1f;color:#fff;padding:8px 14px;text-align:center;font-size:14px">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . $exit . '</div>';
        echo '<script>(function(){var d=document.createElement("div");d.innerHTML='
            . json_encode($html) . ';var n=d.firstChild;'
            . 'if(document.body&&n){document.body.insertBefore(n,document.body.firstChild);}})();</script>' . "\n";
    }
}

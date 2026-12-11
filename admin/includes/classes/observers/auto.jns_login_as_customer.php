<?php
/** Replaces the core Place Order button on Customers detail with zenX Login as Customer. */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }

class zcObserverJnsLoginAsCustomer extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_CUSTOMERS_PLACE_ORDER_BUTTON']);
    }

    public function update(&$class, $eventID, $cInfo, &$contents, &$placeOrderOverride)
    {
        if ($eventID !== 'NOTIFY_ADMIN_CUSTOMERS_PLACE_ORDER_BUTTON') return;
        require_once dirname(__DIR__, 4) . '/catalog/includes/classes/JnsLoginAsCustomerManager.php';
        if (!JnsLoginAsCustomerManager::enabled()) return;
        if (JnsLoginAsCustomerManager::currentAdmin() === null) return;
        $customersId = isset($cInfo->customers_id) ? (int)$cInfo->customers_id : 0;
        if ($customersId <= 0) return;
        $placeOrderOverride = true;
        $contents[] = [
            'align' => 'text-center',
            'text' => '<a class="btn btn-primary" href="'
                . htmlspecialchars(zen_href_link(FILENAME_JNS_LOGIN_AS_CUSTOMER, 'cID=' . $customersId), ENT_QUOTES, 'UTF-8')
                . '">Login as Customer</a>',
        ];
    }
}

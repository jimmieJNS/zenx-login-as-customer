<?php
/** Replaces the core Place Order button on Customers detail with zenX Login as Customer. */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }

class zcObserverZenxLoginAsCustomer extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_CUSTOMERS_PLACE_ORDER_BUTTON']);
    }

    public function update(&$class, $eventID, $cInfo, &$contents, &$placeOrderOverride)
    {
        if ($eventID !== 'NOTIFY_ADMIN_CUSTOMERS_PLACE_ORDER_BUTTON') return;
        require_once dirname(__DIR__, 4) . '/catalog/includes/classes/ZenxLoginAsCustomerManager.php';
        if (!ZenxLoginAsCustomerManager::enabled()) return;
        if (ZenxLoginAsCustomerManager::currentAdmin() === null) return;
        $customersId = isset($cInfo->customers_id) ? (int)$cInfo->customers_id : 0;
        if ($customersId <= 0) return;
        $placeOrderOverride = true;
        $contents[] = [
            'align' => 'text-center',
            'text' => '<a class="btn btn-primary" href="'
                . zen_href_link(FILENAME_ZENX_LOGIN_AS_CUSTOMER, 'cID=' . $customersId)
                . '">Login as Customer</a>',
        ];
    }
}

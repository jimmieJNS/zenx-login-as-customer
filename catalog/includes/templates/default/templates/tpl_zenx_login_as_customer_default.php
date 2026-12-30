<?php 
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Login as Customer landing (errors only; success redirects). */ ?>
<div class="centerColumn" id="zenxLoginAsCustomerDefault">
  <h1><?php echo HEADING_TITLE; ?></h1>
  <p><?php echo htmlspecialchars((string)($zenxLoginError ?? TEXT_ZENX_LOGIN_AS_CUSTOMER_INVALID), ENT_QUOTES, 'UTF-8'); ?></p>
  <p><a href="<?php echo zen_href_link(FILENAME_LOGIN, '', 'SSL'); ?>">Go to customer login</a></p>
</div>

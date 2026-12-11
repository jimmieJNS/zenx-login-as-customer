<?php /** zenX Login as Customer landing (errors only; success redirects). */ ?>
<div class="centerColumn" id="jnsLoginAsCustomerDefault">
  <h1><?php echo HEADING_TITLE; ?></h1>
  <p><?php echo htmlspecialchars((string)($jnsLoginError ?? TEXT_JNS_LOGIN_AS_CUSTOMER_INVALID), ENT_QUOTES, 'UTF-8'); ?></p>
  <p><a href="<?php echo zen_href_link(FILENAME_LOGIN, '', 'SSL'); ?>">Go to customer login</a></p>
</div>

<?php
/** VIP Shop entry route. Visitors see an introduction; players view the shop. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('vipshop');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/vipshop', true, 303);
exit;

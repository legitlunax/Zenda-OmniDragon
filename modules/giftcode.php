<?php
/** Gift code entry route. Visitors see an introduction; players redeem codes. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('giftcode');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/giftcode', true, 303);
exit;

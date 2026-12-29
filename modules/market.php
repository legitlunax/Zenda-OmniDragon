<?php
/** Market entry route. Visitors see an introduction; players use Item Market. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('itemmarket');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/itemmarket', true, 303);
exit;


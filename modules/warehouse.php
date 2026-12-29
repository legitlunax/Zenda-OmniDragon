<?php
/** Warehouse entry route. Visitors see an introduction; players view their warehouse. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('warehouse');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/warehouse', true, 303);
exit;

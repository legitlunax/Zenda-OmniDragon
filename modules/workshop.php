<?php
/** Workshop entry route. Visitors see an introduction; players use the workshop. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('workshop');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/workshop', true, 303);
exit;

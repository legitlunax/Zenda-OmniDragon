<?php
/** Community Rewards entry route. Visitors see an introduction; players view rewards. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('voteshop');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/voteshop', true, 303);
exit;

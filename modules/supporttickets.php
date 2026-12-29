<?php
/** Support tickets entry route. Visitors see an introduction; players view tickets. */
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('supporttickets');
    return;
}
header('Location: ' . __BASE_URL__ . 'usercp/supporttickets', true, 303);
exit;

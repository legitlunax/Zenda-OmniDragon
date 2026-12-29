<?php
if (!defined('access') || !access) die();
use WebEngine\Backend\CastleSiege\Copy;

try {
    $siegePage = is_string($_GET['siege_page'] ?? null) && ctype_digit($_GET['siege_page']) ? max(1,min(42949669,(int)$_GET['siege_page'])) : 1;
    $siegeView = backend()->services()->get('castle.siege')->publicView($siegePage);
    if (empty($siegeView['enabled'])) throw new DomainException(Copy::text('The Castle Siege module is disabled.'));
    if (empty($castleSiegeWithinRankings)) {
        echo '<section class="nr-page"><nav class="nr-nav" aria-label="'.Copy::html('Rankings').'"><div class="nr-nav-main"><a href="'.Copy::escape(__BASE_URL__.'rankings/').'"><i class="fa-solid fa-trophy" aria-hidden="true"></i>'.Copy::html('Rankings').'</a><a class="active" aria-current="page" href="'.Copy::escape(__BASE_URL__.'rankings/castlesiege/').'"><i class="fa-solid fa-chess-rook" aria-hidden="true"></i>Castle Siege</a></div></nav>';
    }
    require __DIR__.'/castlesiege/view.php';
    if (empty($castleSiegeWithinRankings)) echo '</section>';
} catch (DomainException $error) {
    echo '<div class="cs-notice" role="alert">'.Copy::escape($error->getMessage()).'</div>';
} catch (Throwable $error) {
    $reference = \WebEngine\Backend\Support\ErrorHandler::report($error, 'castle.siege', 'public-view', 'CASTLE_SIEGE_VIEW_FAILED');
    echo '<div class="cs-notice" role="alert">'.Copy::html('Castle information is temporarily unavailable.').' '.Copy::html('Reference').': '.Copy::escape($reference).'</div>';
}

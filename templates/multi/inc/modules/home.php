<?php
require_once dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php';
if (!class_exists('SiteBranding', false)) require_once dirname(__DIR__, 4).'/includes/classes/class.sitebranding.php';
if(!defined('access') or !access) die();

$homeLocale = $_SESSION['language_display'] ?? config('language_default', true);

$ht = $publicContentData['copy']['home'];
$st = $publicContentData['copy']['systems'];
$homeDiscord = $publicContentData['discord'];
$he = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$homeNews = $publicContentData['news'];
$eventConfig = $homeEventData['config'];
// The homepage list stays compact; the pager still reaches the remaining events.
$homeEventPageSize = max(1, min((int)$homeEventData['page_size'], 8));
$homeNow = $homeEventData['now'];
$homeEvents = $homeEventData['events'];
// Homepage illustrations belong to this template; schedules remain server-driven.
$homeEventArt = json_decode(file_get_contents(__DIR__.'/../home-event-art.json'), true);
$homeEventArtFile = static function($key) use ($homeEventArt) {
    return $homeEventArt['events'][(string)$key] ?? $homeEventArt['fallback'];
};
$homeEventCopy=\WebEngine\Backend\PublicSite\Copy::get('event-status',$homeLocale);
?>
<div class="gb-home">
    <h1 class="sr-only"><?php echo $he(config('server_name',true)); ?> — MU Online</h1>
    <section class="gb-home-grid gb-home-grid-top">
        <?php include __DIR__.'/home-news.php'; ?>
        <aside class="gb-side-stack">
            <?php include __DIR__.'/new-players.php'; ?>
            <?php if($homeDiscord!==''): ?><article class="gb-community"><i class="fa-brands fa-discord"></i><div><strong><?php echo $he($ht['community']); ?></strong><p><?php echo $he($st['discord_text']); ?></p></div><a href="<?php echo $he($homeDiscord); ?>" target="_blank" rel="noopener"><?php echo $he($st['discord_action']); ?></a></article><?php endif; ?>
        </aside>
    </section>
    <section class="gb-home-grid gb-home-grid-events">
    <section class="gb-home-card gb-events-card" data-home-events data-page-size="<?php echo $homeEventPageSize; ?>" data-server-now="<?php echo $homeNow->getTimestamp()*1000; ?>" data-event-zone="<?php echo $he($eventConfig['timezone']??'UTC'); ?>" data-event-endpoint="<?php echo $he(__BASE_URL__.'api/v1/events?limit=100'); ?>" data-event-active-seconds="<?php echo $homeEventData['active_seconds']; ?>" data-event-start-label="<?php echo $he($ht['next']); ?>" data-event-end-label="<?php echo $he($homeEventCopy['ends']); ?>">
        <header><h2><i class="fa-solid fa-bolt"></i><?php echo $he($ht['events']); ?></h2><a href="<?php echo __BASE_URL__; ?>info/?tab=events"><?php echo $he($ht['events_page']); ?> <i class="fa-solid fa-arrow-right"></i></a></header>
        <div class="gb-events-grid" id="gb-home-events" data-page-size="<?php echo $homeEventPageSize; ?>"><?php foreach($homeEvents as $event): $homeRemaining=max(0,$event[$event['running']?'active_until':'next']->getTimestamp()-$homeNow->getTimestamp()); ?><article class="<?php echo $event['running']?'ev-active':''; ?>" data-event-art="<?php echo $he($event['art']??''); ?>" data-event-key="<?php echo $he(json_encode([$event['name'],$event['category'],$event['times']])); ?>" data-event-last="<?php echo $event['last']->getTimestamp()*1000; ?>" data-event-at="<?php echo $event['next']->getTimestamp()*1000; ?>"><img class="hk-event-art" src="<?php echo __PATH_TEMPLATE_IMG__.'events/'.$he($homeEventArtFile($event['art']??'')); ?>" width="480" height="320" alt="" loading="lazy" decoding="async"><i class="fa-solid <?php echo $he($event['icon']); ?>" aria-hidden="true"></i><div><strong><?php echo $he($event['name']); ?></strong><small data-event-time><?php echo $event[$event['running']?'last':'next']->format('H:i'); ?></small><em data-event-active<?php echo $event['running']?'':' hidden'; ?>><?php echo $he($homeEventCopy['active']); ?></em></div><time><span data-event-label><?php echo $he($event['running']?$homeEventCopy['ends']:$ht['next']); ?></span><b data-event-countdown><?php echo sprintf('%02d:%02d:%02d',intdiv($homeRemaining,3600),intdiv($homeRemaining%3600,60),$homeRemaining%60); ?></b></time></article><?php endforeach; ?></div>
        <?php if(!$homeEvents): ?><p class="gb-empty"><?php echo $he($ht['empty']); ?></p><?php endif; ?>
        <p class="mu-event-zone"><?php echo $he($eventConfig['timezone']??'UTC'); ?></p>
        <?php if(count($homeEvents)>$homeEventPageSize): ?><nav class="gb-events-pager" hidden aria-label="<?php echo $he($ht['events']); ?>">
            <button type="button" data-event-prev><i class="fa-solid fa-chevron-left"></i><?php echo $he($st['previous']); ?></button>
            <span role="status" aria-live="polite"><?php echo $he($st['page']); ?> <b data-event-page>1</b> / <b data-event-pages><?php echo (int)ceil(count($homeEvents)/$homeEventPageSize); ?></b></span>
            <button type="button" data-event-next><?php echo $he($st['next_page']); ?><i class="fa-solid fa-chevron-right"></i></button>
        </nav><?php endif; ?>
    </section>
    <?php include __DIR__.'/home-rankings.php'; ?>
    </section>
    <?php if($publicContentData['cards']): ?><section class="gb-systems" aria-label="<?php echo $he($st['title']); ?>">
        <header class="gb-systems-heading"><h2><?php echo $he($st['title']); ?></h2></header>
        <div class="gb-systems-grid">
            <?php
            $systemCards = array_map(static function($item) use($st){return [$item['key'],$item['icon'],$item['title']??$st[$item['key']],$item['description']??$st[$item['key'].'_desc'],__BASE_URL__.$item['route']];},$publicContentData['cards']);
            foreach($systemCards as $card):
            ?>
            <a class="gb-system-card gb-system-<?php echo $he($card[0]); ?>" href="<?php echo $he($card[4]); ?>">
                <span class="gb-system-art" aria-hidden="true"><span class="gb-system-icon"><i class="fa-solid <?php echo $he($card[1]); ?>"></i></span></span>
                <div class="gb-system-copy"><small><?php echo SiteBranding::html(); ?> SYSTEM</small><h3><?php echo $he($card[2]); ?></h3><p><?php echo $he($card[3]); ?></p><span class="gb-system-action"><?php echo $he($st['open']); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></div>
            </a>
            <?php endforeach; ?>
        </div>
    </section><?php endif; ?>
</div>

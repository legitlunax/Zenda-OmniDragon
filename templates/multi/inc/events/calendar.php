<?php
/**
 * Event calendar panel. The calendar belongs to the server information page,
 * so the page hero stays with the information tabs and this partial renders
 * the schedule itself: server clock, category filters and the event cards.
 *
 * Expected prepared data: $eventCopy, $eventConfig, $eventNow, $eventList,
 * $eventFilter, $eventCountdown and $eventFilterBase.
 */
if(!defined('access') or !access) die();
$eventEscape=function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$eventCategories=\WebEngine\Backend\PublicSite\Presentation::instance()->eventCategoryIcons();
// Only a known category reaches the markup; every other request falls back to the complete list.
$eventFilter=is_string($eventFilter)&&array_key_exists($eventFilter,$eventCategories)?$eventFilter:'all';
// An administratively disabled calendar never lists entries.
if(empty($eventConfig['active']))$eventList=array();
$eventVisible=0;
foreach($eventList as $event)if($eventFilter==='all'||$event['category']===$eventFilter)$eventVisible++;
$eventActiveSeconds=defined('EventCalendar::ACTIVE_SECONDS')?(int)EventCalendar::ACTIVE_SECONDS:300;
$eventSeparator=strpos((string)$eventFilterBase,'?')===false?'?':'&';
?>
<section class="ev-page" data-event-calendar data-event-filter="<?php echo $eventEscape($eventFilter); ?>" data-server-now="<?php echo $eventNow->getTimestamp()*1000; ?>" data-event-zone="<?php echo $eventEscape($eventConfig['timezone']); ?>" data-event-endpoint="<?php echo $eventEscape(__BASE_URL__.'api/v1/events?limit=100'); ?>" data-event-active-seconds="<?php echo $eventActiveSeconds; ?>" data-event-start-label="<?php echo $eventEscape($eventCopy['starts']); ?>" data-event-end-label="<?php echo $eventEscape($eventCopy['ends']); ?>">
 <div class="ev-toolbar"><div class="ev-clock"><small><?php echo $eventEscape($eventCopy['server_time']); ?></small><strong id="ev-server-clock"><?php echo $eventNow->format('H:i:s'); ?></strong><em><?php echo $eventEscape($eventConfig['timezone']); ?></em></div><nav class="ev-legend" aria-label="<?php echo $eventEscape($eventCopy['filters']); ?>"><?php foreach($eventCategories as $category=>$icon): ?><a href="<?php echo $eventEscape($eventFilterBase.$eventSeparator.'category='.$category); ?>" data-event-filter="<?php echo $eventEscape($category); ?>" class="<?php echo $eventFilter===$category?'is-selected':''; ?>"<?php echo $eventFilter===$category?' aria-current="true"':''; ?>><i class="fa-solid <?php echo $icon; ?>" aria-hidden="true"></i><?php echo $eventEscape($eventCopy[$category]); ?></a><?php endforeach; ?></nav></div>
 <div class="ev-grid">
<?php foreach($eventList as $position=>$event): ?>
  <article class="ev-card ev-<?php echo $eventEscape($event['category']); ?> ev-art-<?php echo $eventEscape($event['art']); ?><?php echo $event['running']?' ev-active':''; ?>" data-event-category="<?php echo $eventEscape($event['category']); ?>" data-event-key="<?php echo $eventEscape(json_encode(array($event['name'],$event['category'],$event['times']),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)); ?>" data-event-last="<?php echo $event['last']->getTimestamp()*1000; ?>" data-event-at="<?php echo $event['next']->getTimestamp()*1000; ?>"<?php echo $eventFilter!=='all'&&$event['category']!==$eventFilter?' hidden':''; ?>>
   <div class="ev-art"><span><?php echo $eventEscape($eventCopy[$event['category']]); ?></span><span class="ev-live-badge" data-event-active role="status"<?php echo $event['running']?'':' hidden'; ?>><i class="fa-solid fa-circle" aria-hidden="true"></i><?php echo $eventEscape($eventCopy['active']); ?></span><i class="fa-solid <?php echo $eventEscape($event['icon']); ?>"></i></div>
   <div class="ev-body"><div><small>#<?php echo str_pad((string)($position+1),2,'0',STR_PAD_LEFT); ?></small><h2><?php echo $eventEscape($event['name']); ?></h2></div><time><span data-event-label><?php echo $eventEscape($eventCopy[$event['running']?'ends':'starts']); ?></span><b data-event-countdown><?php echo $eventCountdown($event[$event['running']?'active_until':'next']); ?></b></time><p><i class="fa-regular fa-clock"></i> <?php echo $eventEscape($eventCopy['daily']); ?>: <?php echo $eventEscape(implode(' · ',$event['times'])); ?></p></div>
  </article>
<?php endforeach; ?>
 </div>
 <p class="ev-empty" data-event-empty role="status"<?php echo $eventVisible?' hidden':''; ?>><?php echo $eventEscape($eventCopy['empty']); ?></p>
</section>

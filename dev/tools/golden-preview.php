<?php
/** CLI-only visual sample. No CMS bootstrap, scheduler, database or real accounts. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('access', true);
$template = dirname(__DIR__, 2).'/templates/golden/';
$asset = 'file:///'.str_replace('\\', '/', $template);
define('__BASE_URL__', '#');
define('__PATH_TEMPLATE__', $asset);
define('__PATH_TEMPLATE_IMG__', $asset.'img/');
define('__PATH_TEMPLATE_CSS__', $asset.'css/');
define('__PATH_TEMPLATE_JS__', $asset.'js/');
// Cache lookup is deliberately absent; article images use the template fallbacks.
define('__PATH_NEWS_CACHE__', __DIR__.'/golden-synthetic-cache-not-present/');
function config($key, $return = true) {
    return ['server_name'=>'MU Online','language_default'=>'en','maximum_online'=>1000][$key] ?? '';
}
function check_value($value) { return $value !== null && $value !== ''; }
function isLoggedIn() { return false; }
function loadCache($key) {
    $articles = [];
    foreach (['A new chapter begins','Castle Siege: prepare your guild','Discover the Golden Invasion','Community event this weekend'] as $i=>$title) {
        $articles[] = ['news_id'=>$i,'news_title'=>base64_encode($title),'news_date'=>1791986400-$i*86400,'news_author'=>'Sample news'];
    }
    return $articles;
}
function templateBuildNavbar() {
    echo '<ul>';
    foreach (['Home','Info','Downloads','Rankings','Events'] as $i=>$label) {
        echo '<li><a href="#"'.($i===0?' aria-current="page"':'').'>'.$label.'</a></li>';
    }
    echo '</ul>';
}
$_SESSION = ['language_display'=>'en'];
$_GET = ['page'=>'news'];
$isHomepage = true;
$online_players = 384;
$preferenceCopy = ['color'=>'Color'];
$preferencePalettes = json_decode(file_get_contents($template.'css/palettes.json'), true);
$now = new DateTimeImmutable('2026-10-14 18:00:00', new DateTimeZone('UTC'));
$events = [];
foreach (['blood'=>'Blood Castle','devil'=>'Devil Square','chaos'=>'Chaos Castle','dragon'=>'Red Dragon','golden'=>'Golden Invasion','kundun'=>'Kundun'] as $art=>$name) {
    $events[] = ['name'=>$name,'art'=>$art,'category'=>'event','times'=>['19:00'],'running'=>false,'icon'=>'fa-bolt','last'=>$now,'next'=>$now->modify('+1 hour')];
}
$homeEventData = ['config'=>['timezone'=>'UTC'],'page_size'=>6,'now'=>$now,'events'=>$events,'active_seconds'=>300];
ob_start();
?>
<!doctype html><html lang="en" data-theme-color="gold"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Golden — synthetic template preview</title>
<?php include $template.'inc/stylesheets.php'; ?>
</head><body class="muex-body">
<?php include $template.'inc/header.php'; include $template.'inc/navigation.php'; ?>
<div id="container"><main id="content"><div class="muex-body-wrap">
<?php include $template.'inc/modules/home.php'; ?>
<section class="panel"><div class="panel-heading"><h2 class="panel-title">Account controls — synthetic sample</h2></div><div class="panel-body"><label for="sample-account">Account name</label><input id="sample-account" class="form-control" placeholder="Account name" autocomplete="off"><p><button type="button" class="btn btn-primary">Sign in</button></p></div></section>
</div></main></div><footer class="footer"><div class="blue-shell"><p>Synthetic preview · No player data or CMS connection.</p></div></footer></body></html>
<?php
$output = __DIR__.'/runtime-golden-preview.html';
file_put_contents($output, ob_get_clean());
echo $output.PHP_EOL;

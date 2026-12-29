<?php
declare(strict_types=1);
// Dedicated loopback fixture. Never include installed CMS/configuration or allow static-file fallback.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$fixtureRoot = getenv('WEBENGINE_PUBLIC_SITE_FIXTURE_ROOT');
$temporaryParent = str_replace('\\', '/', (string)realpath(sys_get_temp_dir()));
$fixtureRealRoot = str_replace('\\', '/', (string)realpath((string)$fixtureRoot));
if (!$fixtureRoot || !preg_match('~^'.preg_quote($temporaryParent, '~').'/webengine-public-http-[a-f0-9]{16}$~D', $fixtureRealRoot)) {
    http_response_code(403); exit;
}
$fixturePath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$fixtureLanguage = $_GET['language'] ?? 'en';
$fixtureMode = $_GET['mode'] ?? 'active';
if (!in_array($fixturePath, ['/', '/info/'], true) || !in_array($fixtureLanguage, ['en', 'es', 'pt'], true)
    || !in_array($fixtureMode, ['active', 'empty'], true) || array_diff(array_keys($_GET), ['language', 'mode'])) {
    http_response_code(404); echo 'Fixture route unavailable.'; exit;
}
require dirname(__DIR__, 2).'/includes/backend/autoload.php';
use WebEngine\Backend\PublicSite\Shell;
use WebEngine\Backend\PublicSite\RankingTicker;
use WebEngine\Backend\PublicSite\HomeEvents;
use WebEngine\Backend\PublicSite\HomeRankings;
use WebEngine\Backend\Support\RequestContext;

$fixtureCounters = ['services' => [], 'online' => 0, 'ranking_config' => 0, 'rankings' => 0, 'honor' => 0,
    'calendar' => 0, 'calendar_config' => 0, 'upcoming' => 0, 'clock' => 0, 'cache_reads' => 0,
    'scheduler_refresh' => 0, 'scheduler_due' => 0, 'database' => 0, 'module_configs' => [], 'failure' => false];
final class PublicHttpScheduler {
    public function refreshCache(string $file, bool $force): void {
        if ($file !== 'news.cache' || $force) throw new LogicException('Unexpected synthetic scheduler call.');
        ++$GLOBALS['fixtureCounters']['scheduler_refresh'];
    }
    public function runDue(): void { ++$GLOBALS['fixtureCounters']['scheduler_due']; }
}
final class PublicHttpCatalog {
    public array $items = [];
    public function get(string $name) {
        $GLOBALS['fixtureCounters']['services'][] = $name;
        if (!isset($this->items[$name])) throw new LogicException('Unexpected fixture service.');
        return $this->items[$name];
    }
}
final class PublicHttpBackend {
    public PublicHttpCatalog $catalog;
    public function __construct() { $this->catalog = new PublicHttpCatalog(); }
    public function services(): PublicHttpCatalog { return $this->catalog; }
    public function legacyEnabled(string $name): bool {
        if ($name !== 'info') throw new LogicException('Unexpected legacy fixture module.');
        return true;
    }
}
function backend(): PublicHttpBackend { return $GLOBALS['fixtureBackend']; }
class Connection {
    public static function Database(string $name) {
        ++$GLOBALS['fixtureCounters']['database'];
        throw new LogicException('Fixture must not open a database connection.');
    }
}
class Account { public function __construct() { throw new LogicException('Fixture must inject its online reader.'); } }
class NewRankings { public function __construct() { throw new LogicException('Fixture must inject its ranking reader.'); } }
final class PublicHttpRanking {
    public function tickerLeaders(): array {
        return [['title' => 'Levels', 'slug' => 'levels', 'name' => 'Leader<One>', 'guild' => false, 'fame' => false],
            ['title' => 'Guilds', 'slug' => 'top-guilds', 'name' => 'Guild&One', 'guild' => true, 'fame' => false]];
    }
    /** The homepage panel reads the same enabled player rankings. */
    public function rankingVisible($slug): bool { return $slug === 'levels'; }
    public function loadAll(): array {
        return [['slug' => 'levels', 'title' => 'Levels', 'columns_definition' => json_encode([
            ['col' => 'Name', 'label' => 'Character Name', 'type' => 'character_name'],
            ['col' => 'cLevel', 'label' => 'Level', 'type' => 'number', 'format' => '0,,,.'],
        ], JSON_THROW_ON_ERROR)]];
    }
    public function getOrFetch(string $slug): array {
        return $slug === 'levels'
            ? [['Name' => 'Leader<One>', 'Class' => 0, 'cLevel' => 42], ['Name' => 'Second<Two>', 'Class' => 1, 'cLevel' => 7]]
            : [];
    }
}
final class PublicHttpHonor {
    public function entries(): array {
        return [['characters' => [['name' => 'Honor<One>'], ['name' => 'HonorTwo']], 'account_name' => 'PRIVATE-SYNTHETIC', 'total' => 987654]];
    }
}
final class PublicHttpCalendar {
    public function config(): array {
        ++$GLOBALS['fixtureCounters']['calendar_config'];
        return ['active' => $GLOBALS['fixtureMode'] === 'active', 'timezone' => 'UTC', 'homepage_limit' => 1];
    }
    public function upcoming(int $limit, DateTimeImmutable $now): array {
        ++$GLOBALS['fixtureCounters']['upcoming'];
        if ($limit !== 0 || $now->format('c') !== '2026-10-09T10:00:00+00:00') throw new LogicException('Unexpected calendar snapshot.');
        return [
            ['name' => 'Scheduled <invasion>', 'category' => 'invasion', 'times' => ['10:15'], 'art' => 'blood_castle', 'icon' => 'fa-dragon',
                'running' => false, 'last' => $now->modify('-1 day'), 'next' => $now->modify('+15 minutes'), 'active_until' => $now->modify('-1 day +5 minutes')],
            ['name' => 'Active & event', 'category' => 'event', 'times' => ['09:58'], 'art' => 'chaos_castle', 'icon' => 'fa-bolt',
                'running' => true, 'last' => $now->modify('-2 minutes'), 'next' => $now->modify('+23 hours 58 minutes'), 'active_until' => $now->modify('+3 minutes')],
        ];
    }
}
function check_value($value): bool { return $value !== null && $value !== ''; }
function isLoggedIn(): bool { return false; }
function canAccessAdminCP(string $name): bool { return false; }
function config(string $key, bool $return = false) {
    if (!array_key_exists($key, $GLOBALS['config'])) throw new LogicException('Unexpected fixture config key.');
    $value = $GLOBALS['config'][$key];
    if ($return) return $value;
    echo $value;
}
function webengineConfigs(): array { return $GLOBALS['config']; }
function loadConfig(string $name): array {
    // Current footer reads guild link visibility; keep it synthetic and disabled.
    if ($name === 'guilds') return ['active'=>false];
    if ($name !== 'navbar') throw new LogicException('Unexpected fixture configuration file.');
    $elements = [];
    foreach (['home' => '', 'info' => 'info/', 'rankings' => 'rankings/'] as $phrase => $link) {
        $elements[] = ['active' => true, 'type' => 'internal', 'link' => $link, 'phrase' => $phrase,
            'visibility' => 'guest', 'newtab' => false, 'icon' => ''];
    }
    return $elements;
}
function lang(string $phrase, bool $return = false) {
    $value = $GLOBALS['lang'][$phrase] ?? null;
    if ($return) return $value;
    echo $value;
}
function loadModuleConfigs(string $name): void {
    if ($name !== 'info') throw new LogicException('Unexpected module config.');
    $GLOBALS['fixtureCounters']['module_configs'][] = $name;
}
function loadCache(string $name): array {
    ++$GLOBALS['fixtureCounters']['cache_reads'];
    $GLOBALS['fixtureScheduler']->refreshCache($name, false);
    return [['news_id' => 1, 'news_title' => base64_encode('Fixture <update>'), 'news_author' => 'Fixture & Editor', 'news_date' => 1791532800],
        ['news_id' => 2, 'news_title' => base64_encode('Second update'), 'news_author' => 'Fixture Editor', 'news_date' => 1791446400]];
}
function message(string $type, string $text): void { throw new LogicException('Unexpected module error response.'); }

$fixtureBackend = new PublicHttpBackend(); $fixtureScheduler = new PublicHttpScheduler();
$fixtureBackend->catalog->items = [
    'public.shell' => new Shell(static function () { ++$GLOBALS['fixtureCounters']['online']; return '17'; }),
    'public.ticker' => new RankingTicker(
        static function (): array { ++$GLOBALS['fixtureCounters']['ranking_config']; return ['active' => $GLOBALS['fixtureMode'] === 'active']; },
        static function (): PublicHttpRanking { ++$GLOBALS['fixtureCounters']['rankings']; return new PublicHttpRanking(); },
        static function (): PublicHttpHonor { ++$GLOBALS['fixtureCounters']['honor']; return new PublicHttpHonor(); }),
    'public.home-events' => new HomeEvents(
        static function (): PublicHttpCalendar { ++$GLOBALS['fixtureCounters']['calendar']; return new PublicHttpCalendar(); },
        static function (DateTimeZone $zone): DateTimeImmutable { ++$GLOBALS['fixtureCounters']['clock']; return new DateTimeImmutable('2026-10-09 10:00:00', $zone); }),
    'public.home-rankings' => new HomeRankings(
        static function (): PublicHttpRanking { return new PublicHttpRanking(); }),
];
$sourceRoot = str_replace('\\', '/', dirname(__DIR__, 2));
$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
define('access', 'index'); define('__BASE_URL__', 'http://127.0.0.1:'.$port.'/');
define('__PATH_TEMPLATES__', $sourceRoot.'/templates/');
define('__PATH_TEMPLATE_ROOT__', $sourceRoot.'/templates/default/');
define('__PATH_TEMPLATE__', __BASE_URL__.'templates/default/');
define('__PATH_TEMPLATE_CSS__', __PATH_TEMPLATE__.'css/'); define('__PATH_TEMPLATE_JS__', __PATH_TEMPLATE__.'js/');
define('__PATH_TEMPLATE_IMG__', __PATH_TEMPLATE__.'img/'); define('__PATH_NEWS_CACHE__', $fixtureRealRoot.'/news/');
define('__PATH_LANGUAGES__', $fixtureRealRoot.'/languages/'); define('__PATH_MODULES__', $fixtureRealRoot.'/modules/');
define('__WEBENGINE_VERSION__', 'synthetic');
$config = ['language_default' => 'en', 'language_switch_active' => true, 'website_template' => 'default',
    'server_name' => 'Fixture Realm', 'website_title' => 'Fixture Realm | MU Online', 'website_public_url' => __BASE_URL__,
    'server_info_season' => 'Season fixture', 'server_info_exp' => '100x', 'server_info_drop' => '50%', 'maximum_online' => 100,
    'website_meta_description' => 'Synthetic public page fixture.', 'social_link_discord' => 'https://fixture.invalid/community'];
$lang = []; $custom = []; $tSettings = [];
$_SESSION = ['language_display' => $fixtureLanguage];
$_GET['page'] = $fixturePath === '/' ? 'news' : 'info'; $_GET['subpage'] = '';
$_REQUEST = $_GET;
RequestContext::start('public.fixture', 'render');
date_default_timezone_set('UTC');
register_shutdown_function(static function () use ($fixtureRealRoot, $fixturePath, $fixtureLanguage, $fixtureMode): void {
    $GLOBALS['fixtureScheduler']->runDue();
    $record = ['path' => $fixturePath, 'language' => $fixtureLanguage, 'mode' => $fixtureMode, 'counters' => $GLOBALS['fixtureCounters']];
    file_put_contents($fixtureRealRoot.'/diagnostics.jsonl', json_encode($record, JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
});
set_error_handler(static function (int $severity): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new RuntimeException('Unexpected fixture PHP diagnostic.');
});
header('Content-Type: text/html; charset=UTF-8'); header('Cache-Control: no-store');
ob_start();
try {
    require $sourceRoot.'/includes/classes/class.handler.php';
    (new Handler())->loadPage();
    echo ob_get_clean();
} catch (Throwable $error) {
    ob_end_clean(); $fixtureCounters['failure'] = true;
    $fixtureCounters['failure_class'] = get_class($error);
    $fixtureCounters['failure_file'] = basename($error->getFile());
    $fixtureCounters['failure_line'] = $error->getLine();
    http_response_code(500); echo 'Synthetic public fixture failed.';
}

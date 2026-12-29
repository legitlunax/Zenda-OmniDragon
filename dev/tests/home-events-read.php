<?php
declare(strict_types=1);
/** Synthetic homepage preparation and fixed-clock legacy/current markup comparison. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/backend/autoload.php';
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
use WebEngine\Backend\PublicSite\HomeEvents;
use WebEngine\Backend\Kernel;

$homeEventChecks = 0;
function homeEventCheck(bool $ok, string $label): void {
    global $homeEventChecks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$homeEventChecks;
}
function homeEventThrows(callable $operation, Throwable $expected, string $label): void {
    try { $operation(); }
    catch (Throwable $error) { homeEventCheck($error === $expected, $label); return; }
    throw new RuntimeException('FAIL: '.$label.' did not propagate');
}
final class HomeEventCalendarFixture {
    public array $settings;
    public array $rows = [];
    public array $calls = [];
    public ?Throwable $failure = null;
    public string $failAt = '';
    public function __construct(array $settings) { $this->settings = $settings; }
    public function config(): array {
        $this->calls[] = ['config'];
        if ($this->failAt === 'config') throw $this->failure;
        return $this->settings;
    }
    public function upcoming(int $limit, DateTimeImmutable $now): array {
        $this->calls[] = ['upcoming', $limit, $now];
        if ($this->failAt === 'upcoming') throw $this->failure;
        return $this->rows;
    }
}
function homeEventCleanup(string $path, string $ownedRoot): void {
    $root = str_replace('\\', '/', (string)realpath($ownedRoot));
    $resolved = str_replace('\\', '/', (string)realpath($path));
    if ($root === '' || ($resolved !== $root && strpos($resolved, $root.'/') !== 0)) {
        throw new RuntimeException('Refusing cleanup outside the owned home-event fixture.');
    }
    foreach (new DirectoryIterator($path) as $item) {
        if ($item->isDot()) continue;
        if ($item->isDir() && !$item->isLink()) homeEventCleanup($item->getPathname(), $ownedRoot);
        else unlink($item->getPathname());
    }
    rmdir($path);
}
// Presentation helpers are synthetic; the installed CMS, scheduler and cache loader are never included.
function config($key, $return = false) { return $GLOBALS['home_event_configuration'][$key] ?? null; }
function check_value($value): bool { return $value !== null && $value !== ''; }
function loadCache($file) { return []; }
function isLoggedIn(): bool { return $GLOBALS['home_event_signed_in']; }
// The merged account card renders the same hidden CSRF field the login module expects.
function csrf_field() { return '<input type="hidden" name="csrf_token" value="'.str_repeat('a',64).'">'; }
function homeEventRender(string $file, string $locale, array $homeEventData, DateTimeImmutable $fixedNow): string {
    $_SESSION = ['language_display'=>$locale];
    $online_players = 123;
    // The homepage ranks panel is prepared by its own service; the schedule
    // fixture supplies an empty group list so it never reads a ranking source.
    $homeRankingData = ['groups'=>[], 'limit'=>10];
    $publicContentData=['news'=>[], 'discord'=>'https://discord.invalid/fixture', 'cards'=>array_map(static function($key){$map=['vip'=>['fa-gem','usercp/vipshop'],'support'=>['fa-headset','usercp/supporttickets'],'vote'=>['fa-check-to-slot','usercp/voteshop']];return ['key'=>$key,'icon'=>$map[$key][0],'route'=>$map[$key][1]];},['vip','support','vote']), 'copy'=>['home'=>\WebEngine\Backend\PublicSite\Copy::get('home',$locale),'systems'=>\WebEngine\Backend\PublicSite\Copy::get('systems',$locale)]];
    ob_start();
    try { include $file; return (string)ob_get_contents(); }
    finally { ob_end_clean(); }
}

$factoryCalls = 0; $clockCalls = [];
$fixedNow = new DateTimeImmutable('2026-10-09T12:02:30-03:00');
$calendar = new HomeEventCalendarFixture(['active'=>true, 'timezone'=>'America/Argentina/Buenos_Aires', 'homepage_limit'=>0]);
$calendar->rows = [['name'=>'Synthetic event', 'running'=>true]];
$service = new HomeEvents(function () use (&$factoryCalls, $calendar) { ++$factoryCalls; return $calendar; },
    function (DateTimeZone $zone) use (&$clockCalls, $fixedNow) { $clockCalls[]=$zone->getName(); return $fixedNow; });
homeEventCheck($factoryCalls === 0 && $calendar->calls === [] && $clockCalls === [], 'Construction remains lazy');
$read = $service->read();
homeEventCheck($factoryCalls === 1 && $calendar->calls[0] === ['config'], 'Each read resolves one calendar and its configuration');
homeEventCheck($read['config'] === $calendar->settings && $read['page_size'] === 1, 'Config is preserved and page size retains its minimum');
homeEventCheck($read['now'] === $fixedNow && $clockCalls === ['America/Argentina/Buenos_Aires'], 'Clock receives the configured timezone and returns the same immutable instant');
homeEventCheck($calendar->calls[1] === ['upcoming',0,$fixedNow] && $read['events'] === $calendar->rows,
    'Active homepage delegates an unlimited read with the exact clock object');
homeEventCheck($read['active_seconds'] === EventCalendar::ACTIVE_SECONDS && $read['active_seconds'] === 300,
    'View data supplies the existing five-minute activity duration');
$calendar->settings = ['active'=>false]; $calendar->calls = []; $clockCalls = [];
$inactive = $service->read();
homeEventCheck($inactive['page_size'] === 6 && $inactive['events'] === [], 'Inactive calendar preserves default page size and empty events');
homeEventCheck($calendar->calls === [['config']] && $clockCalls === ['UTC'], 'Inactive calendar still prepares one UTC clock but never requests events');
homeEventCheck($factoryCalls === 2, 'A later read does not retain an old prepared snapshot');
$calendar->settings = ['active'=>'0','homepage_limit'=>99];
homeEventCheck($service->read()['page_size'] === 99 && count($calendar->calls) === 2,
    'Legacy empty active flag and unrestricted configured page size are preserved');

$failure = new RuntimeException('Synthetic calendar failure');
homeEventThrows(function () use ($failure) { (new HomeEvents(function () use ($failure) { throw $failure; }))->read(); }, $failure,
    'Calendar factory failure propagates unchanged');
$calendar->failure = $failure; $calendar->failAt = 'config';
homeEventThrows(function () use ($service) { $service->read(); }, $failure, 'Configuration failure propagates unchanged');
$calendar->failAt = 'upcoming'; $calendar->settings = ['active'=>true];
homeEventThrows(function () use ($service) { $service->read(); }, $failure, 'Schedule failure propagates unchanged');
$calendar->failAt = '';
homeEventThrows(function () use ($calendar,$failure) {
    (new HomeEvents(function () use ($calendar) { return $calendar; }, function () use ($failure) { throw $failure; }))->read();
}, $failure, 'Clock failure propagates unchanged');
$calendar->settings = ['active'=>false,'timezone'=>'Invalid/Fixture'];
$invalidZoneFailed = false;
try { $service->read(); }
catch (Exception $error) { $invalidZoneFailed = true; }
homeEventCheck($invalidZoneFailed, 'Invalid timezone remains a configuration failure');
$calendar->settings = ['active'=>false,'timezone'=>'UTC'];
$before = time(); $liveClock = (new HomeEvents(function () use ($calendar) { return $calendar; }))->read()['now'];
homeEventCheck($liveClock instanceof DateTimeImmutable && $liveClock->getTimezone()->getName() === 'UTC'
    && $liveClock->getTimestamp() >= $before && $liveClock->getTimestamp() <= time(), 'Default clock prepares the current configured-zone instant');

$sourceRoot = dirname(__DIR__, 2);
$ownedRoot = sys_get_temp_dir().'/webengine-home-events-'.bin2hex(random_bytes(8));
foreach (['config','classes','news','view/modules'] as $directory) mkdir($ownedRoot.'/'.$directory,0700,true);
$oldTimezone = date_default_timezone_get(); date_default_timezone_set('UTC');
define('access','fixture');
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_TEMPLATE_IMG__',__BASE_URL__.'templates/default/img/');
define('__PATH_CONFIGS__',$ownedRoot.'/config/');
define('__PATH_CLASSES__',$ownedRoot.'/classes/');
define('__PATH_NEWS_CACHE__',$ownedRoot.'/news/');
$GLOBALS['home_event_configuration'] = ['language_default'=>'en','social_link_discord'=>'https://discord.invalid/fixture',
    'server_name'=>'Fixture Realm','maximum_online'=>500];
$GLOBALS['home_event_signed_in'] = false;
try {
    file_put_contents($ownedRoot.'/classes/class.events.php', '<?php require_once '.var_export($sourceRoot.'/includes/classes/class.events.php',true).';');
    foreach (['home-news.php','new-players.php','home-rankings.php'] as $name) { $body=file_get_contents($sourceRoot.'/templates/default/inc/modules/'.$name);$body=str_replace("dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php'",var_export($sourceRoot.'/includes/backend/src/PublicSite/Copy.php',true),$body);file_put_contents($ownedRoot.'/view/modules/'.$name,$body); }
    copy($sourceRoot.'/templates/default/inc/home-event-art.json',$ownedRoot.'/view/home-event-art.json');
    $currentSource = str_replace("\r\n", "\n", (string)file_get_contents($sourceRoot.'/templates/default/inc/modules/home.php'));
    $currentSource=str_replace("dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php'",var_export($sourceRoot.'/includes/backend/src/PublicSite/Copy.php',true),$currentSource);
    // This literal is the six original homepage preparation statements captured before extraction.
    $legacyPreparation = <<<'PHP'
require_once __PATH_CLASSES__.'class.events.php';
$eventCalendar=new EventCalendar(); $eventConfig=$eventCalendar->config();
$homeEventPageSize=max(1,(int)($eventConfig['homepage_limit']??6));
$homeNow=new DateTimeImmutable('now',new DateTimeZone($eventConfig['timezone']??'UTC'));
$homeEvents=!empty($eventConfig['active'])?$eventCalendar->upcoming(0,$homeNow):array();
PHP;
    $preparedBindings = <<<'PHP'
$eventConfig = $homeEventData['config'];
$homeEventPageSize = $homeEventData['page_size'];
$homeNow = $homeEventData['now'];
$homeEvents = $homeEventData['events'];
PHP;
    $legacySource = str_replace($preparedBindings,$legacyPreparation,$currentSource);
    $legacySource = str_replace("\$homeEventData['active_seconds']",'EventCalendar::ACTIVE_SECONDS',$legacySource);
    $clockStatement = "\$homeNow=new DateTimeImmutable('now',new DateTimeZone(\$eventConfig['timezone']??'UTC'));";
    // Only line endings and the wall clock are normalized; markup, text, dates and attributes are exact.
    $legacySource = str_replace($clockStatement,'$homeNow=$fixedNow;',$legacySource);
    $currentSource = str_replace($clockStatement,'$homeNow=$fixedNow;',$currentSource);
    file_put_contents($ownedRoot.'/view/modules/legacy-home.php',$legacySource);
    file_put_contents($ownedRoot.'/view/modules/current-home.php',$currentSource);
    $settings = ['active'=>true,'timezone'=>'America/Argentina/Buenos_Aires','homepage_limit'=>1,'events'=>[
        ['active'=>true,'name'=>'Fixture Blood Castle','category'=>'event','icon'=>'fa-shield-halved','art'=>'blood','times'=>['12:00','12:00','18:00']],
        ['active'=>true,'name'=>'Fixture Dragon','category'=>'invasion','icon'=>'fa-dragon','art'=>'dragon','times'=>['12:30']],
        ['active'=>false,'name'=>'Hidden fixture','category'=>'boss','icon'=>'fa-crown','art'=>'battle','times'=>['12:01']]
    ]];
    $hashes = []; $activeView = null;
    foreach (['en','es','pt','fr','disabled'] as $case) {
        $settings['active'] = $case !== 'disabled';
        file_put_contents($ownedRoot.'/config/events.json',json_encode($settings,JSON_THROW_ON_ERROR));
        $realCalendar = new EventCalendar($ownedRoot.'/config/events.json');
        $view = (new HomeEvents(function () use ($realCalendar) { return $realCalendar; },
            function (DateTimeZone $zone) use ($fixedNow) { return $fixedNow->setTimezone($zone); }))->read();
        $locale = $case === 'disabled' ? 'en' : $case;
        $legacy = homeEventRender($ownedRoot.'/view/modules/legacy-home.php',$locale,$view,$fixedNow);
        $current = homeEventRender($ownedRoot.'/view/modules/current-home.php',$locale,$view,$fixedNow);
        homeEventCheck($current === $legacy, $case.' prepared homepage retains exact legacy HTML at a fixed clock');
        $hashes[$case] = hash('sha256',$current);
        homeEventCheck(strpos($current,'data-server-now="'.$fixedNow->getTimestamp().'000"') !== false
            && strpos($current,'data-event-active-seconds="300"') !== false, $case.' retains synchronized event clock attributes');
        homeEventCheck(strpos($current,'data-event-endpoint="https://fixture.invalid/api/v1/events?limit=100"') !== false,
            $case.' retains its public refresh endpoint');
        if ($case === 'disabled') {
            homeEventCheck($view['events'] === [] && strpos($current,'Fixture Blood Castle') === false,
                'Disabled homepage still renders its empty-state event section');
        } else {
            $activeView = $view;
            homeEventCheck(count($view['events']) === 2 && $view['events'][0]['name'] === 'Fixture Dragon'
                && $view['events'][0]['running'] === false && $view['events'][1]['running'] === true,
                $case.' retains next-start ordering and active event data');
            homeEventCheck(strpos($current,'data-event-countdown>00:02:30') !== false
                && strpos($current,'data-event-countdown>00:27:30') !== false, $case.' retains exact countdown text');
            homeEventCheck(strpos($current,'class="gb-events-pager"') !== false, $case.' keeps pagination with all configured events');
        }
    }
    // The owned configuration is now disabled; supplied active data must still determine the view.
    $supplied = homeEventRender($ownedRoot.'/view/modules/current-home.php','en',$activeView,$fixedNow);
    homeEventCheck(strpos($supplied,'Fixture Blood Castle') !== false && strpos($supplied,'Fixture Dragon') !== false,
        'Homepage consumes prepared events instead of rereading a conflicting calendar configuration');
    // Exercise the production factory using only this owned root, not installed CMS/configuration.
    mkdir($ownedRoot.'/includes/config',0700,true);
    $kernelSettings = ['active'=>true,'timezone'=>'UTC','homepage_limit'=>2,'events'=>[
        ['active'=>true,'name'=>'Owned composition event','category'=>'event','icon'=>'fa-shield-halved','art'=>'blood','times'=>['12:00']]
    ]];
    $kernelEventsFile = $ownedRoot.'/includes/config/events.json';
    file_put_contents($kernelEventsFile,json_encode($kernelSettings,JSON_THROW_ON_ERROR));
    $kernel = new Kernel($ownedRoot); $connectionCalls = 0;
    $kernel->services()->replace('connections',function () use (&$connectionCalls) {
        ++$connectionCalls;
        throw new RuntimeException('Home-event composition must never resolve a database.');
    });
    $memoizedCalendar = $kernel->services()->get('calendar');
    $composedHomeEvents = $kernel->services()->get('public.home-events');
    $firstComposition = $composedHomeEvents->read();
    homeEventCheck($firstComposition['config'] === $kernelSettings && $firstComposition['page_size'] === 2
        && count($firstComposition['events']) === 1, 'Production home-event factory reads the owned initial configuration');
    $kernelSettings['active'] = false; $kernelSettings['homepage_limit'] = 7;
    file_put_contents($kernelEventsFile,json_encode($kernelSettings,JSON_THROW_ON_ERROR));
    $secondComposition = $composedHomeEvents->read();
    homeEventCheck($secondComposition['config'] === $kernelSettings && $secondComposition['page_size'] === 7
        && $secondComposition['events'] === [], 'Reused production service rereads changed configuration with a fresh calendar');
    homeEventCheck($kernel->services()->get('calendar') === $memoizedCalendar
        && $memoizedCalendar->config()['active'] === true && $memoizedCalendar->config()['homepage_limit'] === 2,
        'Pre-resolved calendar singleton retains its old snapshot without contaminating homepage reads');
    homeEventCheck($kernel->services()->get('public.home-events') === $composedHomeEvents && $connectionCalls === 0,
        'Production home-event composition remains memoized at the service level and database-free');
    // Capture output contains only deterministic hashes of synthetic markup, never operational data.
    if (in_array('--markup-hashes',$argv,true)) echo json_encode($hashes,JSON_THROW_ON_ERROR).PHP_EOL;
    echo 'Home event reads: '.$homeEventChecks.' checks passed.'.PHP_EOL;
} finally {
    date_default_timezone_set($oldTimezone);
    homeEventCleanup($ownedRoot,$ownedRoot);
}

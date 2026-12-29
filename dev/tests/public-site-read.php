<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';
use WebEngine\Backend\PublicSite\Shell;
use WebEngine\Backend\PublicSite\RankingTicker;

$checks = 0;
function publicReadCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
final class PublicReadRankingFixture {
    public array $leaders;
    public function __construct(array $leaders) { $this->leaders = $leaders; }
    public function tickerLeaders(): array { return $this->leaders; }
}
final class PublicReadHonorFixture {
    public array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function entries(): array { return $this->rows; }
}
final class PublicReadHomeFixture {
    public int $reads = 0;
    public function read(): array { ++$this->reads; return ['fixture_home' => true]; }
}
final class PublicReadCatalog {
    public array $items = [];
    public array $resolutions = [];
    public function get(string $name) {
        $this->resolutions[] = $name;
        if (!isset($this->items[$name])) throw new LogicException('Unexpected public fixture service.');
        return $this->items[$name];
    }
}
final class PublicReadBackend {
    public PublicReadCatalog $catalog;
    public function __construct() { $this->catalog = new PublicReadCatalog(); }
    public function services(): PublicReadCatalog { return $this->catalog; }
}
function backend(): PublicReadBackend {
    if (!empty($GLOBALS['publicReadNoInfrastructure'])) throw new LogicException('Pure rendering must not resolve the backend.');
    return $GLOBALS['publicReadBackend'];
}
function check_value($value): bool { return $value !== null && $value !== ''; }
function isLoggedIn(): bool { return false; }
function canAccessAdminCP(string $username): bool { return false; }
class Connection {
    public static function Database(string $name) { throw new LogicException('Public fixtures must not open database connections.'); }
}

$online = '12'; $onlineCalls = 0;
$shell = new Shell(static function () use (&$online, &$onlineCalls) { ++$onlineCalls; return $online; });
publicReadCheck($onlineCalls === 0, 'Shell construction is lazy');
publicReadCheck($shell->read('/', 'https://fixture.invalid/') === ['online_players' => 12, 'is_homepage' => true] && $onlineCalls === 1, 'Shell preserves numeric count and homepage identity');
foreach ([0 => 0, -7 => -7, '18.9' => 18, 'not-a-count' => 0] as $value => $expected) {
    $online = $value;
    publicReadCheck($shell->read('/news/', 'https://fixture.invalid/')['online_players'] === $expected, 'Shell retains the original integer conversion');
}
$online = null;
publicReadCheck($shell->read('/', 'https://fixture.invalid/')['online_players'] === 0, 'Null online count keeps the legacy zero conversion');
foreach ([['/', 'https://fixture.invalid/', true], ['/?page=login', 'https://fixture.invalid/', true],
    ['/login/', 'https://fixture.invalid/', false], ['/realm', 'https://fixture.invalid/realm/', true],
    ['/realm/?lang=es', 'https://fixture.invalid/realm/', true], ['/realm/news/', 'https://fixture.invalid/realm/', false],
    ['/realm-extra/', 'https://fixture.invalid/realm/', false], ['https://fixture.invalid/realm/', 'https://fixture.invalid/realm/', true]] as $case) {
    publicReadCheck($shell->read($case[0], $case[1])['is_homepage'] === $case[2], 'Shell compares the original parsed path with the configured base path');
}
$failure = new RuntimeException('Synthetic online failure');
try { (new Shell(static function () use ($failure) { throw $failure; }))->read('/', 'https://fixture.invalid/'); publicReadCheck(false, 'Online failure must propagate'); }
catch (RuntimeException $error) { publicReadCheck($error === $failure, 'Required online read failure propagates unchanged'); }

$baseLeaders = [['title' => 'Levels', 'slug' => 'levels', 'name' => 'Leader', 'fame' => false, 'guild' => false],
    ['title' => 'Levels', 'slug' => 'hall-of-fame', 'name' => 'Leader', 'fame' => true, 'guild' => false]];
$honorRows = [['position' => 1, 'characters' => [['name' => 'Honor<One>'], ['name' => 'OtherCharacter']],
    'account_name' => 'PRIVATE-ACCOUNT', 'total' => 987654]];
$configuration = ['active' => 1]; $leaderRows = $baseLeaders;
$calls = ['config' => 0, 'rankings' => 0, 'honor' => 0];
$modes = ['config' => false, 'rankings' => false, 'honor' => false];
$ticker = new RankingTicker(
    static function () use (&$configuration, &$calls, &$modes): array { ++$calls['config']; if ($modes['config']) throw new RuntimeException('Synthetic config failure'); return $configuration; },
    static function () use (&$leaderRows, &$calls, &$modes): PublicReadRankingFixture { ++$calls['rankings']; if ($modes['rankings']) throw new RuntimeException('Synthetic ranking failure'); return new PublicReadRankingFixture($leaderRows); },
    static function () use (&$honorRows, &$calls, &$modes): PublicReadHonorFixture { ++$calls['honor']; if ($modes['honor']) throw new RuntimeException('Synthetic Honor failure'); return new PublicReadHonorFixture($honorRows); }
);
publicReadCheck($calls === ['config' => 0, 'rankings' => 0, 'honor' => 0], 'Ticker construction resolves no dependency');
$prepared = $ticker->leaders();
publicReadCheck(array_slice($prepared, 0, 2) === $baseLeaders && $calls === ['config' => 1, 'rankings' => 1, 'honor' => 1], 'Ticker preserves existing ranking order and read count');
publicReadCheck($prepared[2] === ['title' => 'Hall of Honor', 'slug' => 'hall-of-honor', 'name' => 'Honor<One> · OtherCharacter', 'guild' => false, 'fame' => false, 'honor' => true], 'Honor exposes the existing joined public character names');
publicReadCheck(strpos(json_encode($prepared), 'PRIVATE-ACCOUNT') === false && strpos(json_encode($prepared), '987654') === false, 'Honor private account/amount fields are excluded');
$configuration = ['active' => 0]; $before = $calls;
publicReadCheck($ticker->leaders() === [] && $calls['rankings'] === $before['rankings'] && $calls['honor'] === $before['honor'], 'Disabled rankings do not resolve ranking or Honor factories');
$configuration = ['active' => 1]; $modes['config'] = true; $before = $calls;
publicReadCheck($ticker->leaders() === [] && $calls['rankings'] === $before['rankings'] && $calls['honor'] === $before['honor'], 'Unavailable configuration keeps the ticker empty without unrelated reads');
$modes['config'] = false; $modes['rankings'] = true;
publicReadCheck($ticker->leaders() === [$prepared[2]], 'A ranking failure retains the independently available Honor entry');
$modes['rankings'] = false; $modes['honor'] = true;
publicReadCheck($ticker->leaders() === $baseLeaders, 'An Honor failure retains the available ranking leaders');
$modes['rankings'] = true;
publicReadCheck($ticker->leaders() === [], 'Unavailable optional sources produce an empty ticker');
$modes = ['config' => false, 'rankings' => false, 'honor' => false]; $honorRows = [];
publicReadCheck($ticker->leaders() === $baseLeaders, 'Empty Honor does not invent a supporter');
$honorRows = [['characters' => []]];
publicReadCheck($ticker->leaders()[2]['name'] === 'Honored supporter', 'Existing Honor fallback is retained for an entry with no characters');
$honorRows = [['characters' => 'malformed']];
publicReadCheck($ticker->leaders() === $baseLeaders, 'Malformed optional Honor data cannot remove other leaders');

define('access', 'index'); define('__BASE_URL__', 'https://fixture.invalid/');
function publicReadTickerMarkup(array $entries, string $language): string {
    $tickerLeaders = $entries;
    $_SESSION = ['language_display' => $language];
    $GLOBALS['publicReadNoInfrastructure'] = true;
    ob_start();
    try { require dirname(__DIR__, 2).'/templates/default/inc/ranking-ticker.php'; return ob_get_clean(); }
    finally { $GLOBALS['publicReadNoInfrastructure'] = false; }
}
$html = publicReadTickerMarkup($prepared, 'en');
$empty = publicReadTickerMarkup($baseLeaders, 'en');
// The reviewed fixtures are compared as canonical content: a checkout's line endings
// must not decide whether the rendered markup is the reviewed one.
publicReadCheck(\WebEngine\Backend\Integrity\CanonicalContent::digest($html) === '2e22e20fa516df0079a9e4a744c420c0a21518641ea6ffbc54ecd16bf9b5d15e', 'Prepared ticker HTML matches the pre-extraction populated fixture exactly');
publicReadCheck(\WebEngine\Backend\Integrity\CanonicalContent::digest($empty) === '78679d43693825e58d59985c08c6cc7dafe51b5ccfba07f434f90af16d63be54', 'Prepared ticker HTML matches the pre-extraction empty-Honor fixture exactly');
publicReadCheck(publicReadTickerMarkup([], 'en') === '', 'No prepared leaders omit the entire ticker');
foreach (['en' => 'Ranking leaders', 'es' => 'Líderes de rankings', 'pt' => 'Líderes dos rankings'] as $language => $label) {
    $localized = publicReadTickerMarkup($prepared, $language);
    $document = new DOMDocument(); $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<meta charset="utf-8">'.$localized); libxml_clear_errors(); libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);
    publicReadCheck($xpath->query('//aside[@id="ranking-ticker"]')->item(0)->getAttribute('aria-label') === $label, 'Ticker preserves translated accessibility label: '.$language);
    publicReadCheck($xpath->query('//div[@aria-hidden="true"]//a[@tabindex="-1"]')->length === 3 && $xpath->query('//a[contains(@class,"ranking-ticker-tone-gold")]')->length === 2, 'Ticker duplicate keyboard/tone contracts are preserved: '.$language);
}

// Actual Handler with owned language/template stubs, in-memory config and injected prepared services.
$temporaryRoot = str_replace('\\', '/', sys_get_temp_dir()).'/webengine-public-read-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot.'/languages/en', 0700, true)) throw new RuntimeException('Could not create owned public fixture.');
define('__PATH_LANGUAGES__', $temporaryRoot.'/languages/');
define('__PATH_TEMPLATES__', $temporaryRoot.'/templates/');
file_put_contents($temporaryRoot.'/languages/en/language.php', '<?php $lang=[]; return 1;');
try {
    foreach (['default', 'backup', 'custom', 'modern_custom', 'Default', 'BACKUP'] as $template) {
        if (!is_dir($temporaryRoot.'/templates/'.$template)) mkdir($temporaryRoot.'/templates/'.$template, 0700, true);
        file_put_contents($temporaryRoot.'/templates/'.$template.'/index.php', '<?php echo json_encode(["shell"=>$publicShellData??null,"ticker"=>$tickerLeaders??null,"events"=>$homeEventData??null,"rankings"=>$homeRankingData??null],JSON_THROW_ON_ERROR);');
    }
    mkdir($temporaryRoot.'/templates/modern_custom/inc', 0700, true);
    file_put_contents($temporaryRoot.'/templates/modern_custom/inc/stylesheets.php', '<?php // modern stub');
    require dirname(__DIR__, 2).'/includes/classes/class.handler.php';
    $GLOBALS['publicReadBackend'] = new PublicReadBackend();
    $online = 15; $home = new PublicReadHomeFixture(); $homeRankings = new PublicReadHomeFixture();
    backend()->catalog->items = ['public.shell' => $shell, 'public.ticker' => $ticker, 'public.home-events' => $home, 'public.home-rankings' => $homeRankings, 'public.content'=>new class { public function read($locale,$home){return ['fixture_content'=>true];} }];
    $config = ['language_default' => 'en', 'language_switch_active' => false, 'website_template' => 'default'];
    $lang = []; $custom = []; $tSettings = []; $_SESSION = ['language_display' => 'en'];
    $handler = new Handler();
    foreach ([['default', '/', ['public.shell', 'public.ticker', 'public.content', 'public.home-events', 'public.home-rankings']],
        ['default', '/news/', ['public.shell', 'public.ticker', 'public.content']],
        ['backup', '/', ['public.shell']], ['backup', '/news/', ['public.shell']],
        ['custom', '/', []], ['Default', '/', ['public.shell', 'public.ticker', 'public.content', 'public.home-events', 'public.home-rankings']],
        ['BACKUP', '/', ['public.shell']],
        ['modern_custom', '/', ['public.shell', 'public.ticker', 'public.content', 'public.home-events', 'public.home-rankings']],
        ['modern_custom', '/news/', ['public.shell', 'public.ticker', 'public.content']]] as $case) {
        $config['website_template'] = $case[0]; $_SERVER['REQUEST_URI'] = $case[1];
        backend()->catalog->resolutions = [];
        $beforeReads = $home->reads;
        ob_start(); $handler->loadPage(); $view = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        publicReadCheck(backend()->catalog->resolutions === $case[2], 'Handler resolves only required public reads for '.$case[0].' '.$case[1]);
        publicReadCheck($home->reads === $beforeReads + (in_array('public.home-events', $case[2], true) ? 1 : 0), 'Home-event reads are lazy at the actual page boundary');
        if ($case[0] === 'custom') publicReadCheck($view === ['shell' => null, 'ticker' => null, 'events' => null, 'rankings' => null], 'Custom templates do not receive unsolicited default-template reads');
        else publicReadCheck($view['shell'] === ['online_players' => 15, 'is_homepage' => $case[1] === '/'], 'Default/backup Handler supplies the compatible shell contract');
        publicReadCheck($view['rankings'] === (in_array('public.home-rankings', $case[2], true) ? ['fixture_home' => true] : null),
            'The home rankings read reaches the template only where it was resolved: '.$case[0].' '.$case[1]);
    }
} finally {
    foreach (['default', 'backup', 'custom', 'modern_custom', 'Default', 'BACKUP'] as $template) {
        $incPath = $temporaryRoot.'/templates/'.$template.'/inc/stylesheets.php';
        if (is_file($incPath)) unlink($incPath);
        if (is_dir($temporaryRoot.'/templates/'.$template.'/inc')) rmdir($temporaryRoot.'/templates/'.$template.'/inc');
        $path = $temporaryRoot.'/templates/'.$template.'/index.php';
        if (is_file($path)) unlink($path);
        if (is_dir(dirname($path))) rmdir(dirname($path));
    }
    unlink($temporaryRoot.'/languages/en/language.php');
    rmdir($temporaryRoot.'/languages/en'); rmdir($temporaryRoot.'/languages');
    if (is_dir($temporaryRoot.'/templates')) rmdir($temporaryRoot.'/templates');
    rmdir($temporaryRoot);
}
echo "PASS: $checks public site read/controller contracts. Synthetic factories, pure markup and owned language/template stubs only.\n";

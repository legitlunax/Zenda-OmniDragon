<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
// The Community Rewards screen reaches Commerce Core through the gateway, and
// the Discord link is one of the things that screen owns.
require_once dirname(__DIR__, 2) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Discord\Settings;
use WebEngine\Backend\Discord\Client;
use WebEngine\Backend\Discord\Links;
use WebEngine\Backend\Discord\LinkFlow;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Http\Request;

final class DiscordWebServices
{
    public $items = [];
    public function get(string $name) { if (!array_key_exists($name, $this->items)) throw new RuntimeException('Unexpected fixture service: ' . $name); return $this->items[$name]; }
}
final class DiscordWebConfiguration
{
    public $values = [];
    public $writes = [];
    public $reads = [];
    public function json(string $name, array $defaults = []): array { $this->reads[] = $name; return $this->values[$name] ?? $defaults; }
    public function save(string $name, array $value): void { $this->values[$name] = $value; $this->writes[] = [$name, $value]; }
    public function update(string $name, callable $operation, array $defaults = []): array
    {
        $updated = $operation($this->values[$name] ?? $defaults);
        $this->save($name, $updated);
        return $updated;
    }
    public function legacy(): array { return ['admins' => ['owner' => 100, 'admin' => 50, 'moderator' => 1]]; }
}
final class DiscordWebLogger
{
    public $events = [];
    public function error(...$arguments): void { $this->events[] = ['error', $arguments]; }
    public function audit(...$arguments): void { $this->events[] = ['audit', $arguments]; }
}
final class DiscordWebBackend
{
    public $catalog; public $configuration; public $log;
    public function __construct() { $this->catalog = new DiscordWebServices(); $this->configuration = new DiscordWebConfiguration(); $this->log = new DiscordWebLogger(); }
    public function services(): DiscordWebServices { return $this->catalog; }
    public function config(): DiscordWebConfiguration { return $this->configuration; }
    public function logger(): DiscordWebLogger { return $this->log; }
}
final class DiscordWebLimiter
{
    public $calls = [];
    public $blocked = false;
    public function consume(...$arguments): bool { $this->calls[] = $arguments; if ($this->blocked) throw new RuntimeException('Fixture rate limit.'); return true; }
}
function backend(): DiscordWebBackend { return $GLOBALS['discordWebBackend']; }
function check_value($value): bool { return $value !== null && $value !== ''; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture-csrf">'; }
function csrf_validate(): bool { return $GLOBALS['fixtureCsrf']; }
function isLoggedIn(): bool { return ($_SESSION['valid'] ?? false) === true; }
function config(string $key, bool $return = false) { return $key === 'admins' ? ['owner' => 100, 'admin' => 50, 'moderator' => 1] : ($key === 'character_avatars_dir' ? 'avatars' : null); }
function message(string $type, string $text): void { $GLOBALS['fixtureMessages'][] = [$type, $text]; }
function redirect(int $type = 1, string $target = '', int $delay = 0): void { $GLOBALS['fixtureRedirect'] = [$type, $target, $delay]; if ($type !== 2) exit; }
function admincp_allowed(string $module, ?string $method = null): bool { return AdminPolicy::allows(config('admins', true), (string)($_SESSION['username'] ?? ''), $module, $method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET')); }
function lang(string $key, bool $return = true): string { return $key; }
function loadModuleConfigs(string $name): void { }
function mconfig(string $name) { return $name === 'active'; }
function guildProfile(string $name): string { return htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); }
class weProfiles
{
    public function setType(string $type): void { }
    public function setRequest($request): void { $GLOBALS['fixtureProfileRequest'] = $request; }
    public function data(): array { return [time(), 'CacheChar', 0, 400, 10, 5, 5, 5, 5, 0, 0, 0, '', 0, 1, 100, 0, 0, 0, '']; }
}
class NewRankings { public function findPositions(string $name, bool $fresh): array { return []; } }
/**
 * The public profile reads, in the shape the profile page expects.
 *
 * The owner of the cached character is resolved through the character table
 * and the Discord link is then asked about that owner, so a viewer never
 * reaches an account name of their own.
 */
final class DiscordWebProfiles
{
    public function maximumStats(): int { return 10; }
    public function discord(string $character): ?array
    {
        $owner = Connection::Database('MuOnline')->query_fetch_single('SELECT owner_account FROM Character WHERE Name = ?', [$character]);
        if (!is_array($owner) || !is_string($owner['owner_account'] ?? null) || trim($owner['owner_account']) === '') return null;
        return backend()->catalog->items['discord.links']->findForAccount(trim($owner['owner_account']));
    }
}
class Connection
{
    public static $queries = [];
    public static function Database(string $name) { if ($name !== 'MuOnline') throw new RuntimeException('Unexpected profile database alias.'); return new self(); }
    public function query_fetch_single(string $sql, array $parameters): array
    {
        self::$queries[] = [$sql, $parameters];
        if ($parameters !== ['CacheChar']) throw new RuntimeException('Profile ownership must use the cached canonical character name.');
        return ['owner_account' => 'RealOwner'];
    }
}
final class DiscordWebLinks
{
    public $lookups = [];
    public function findForAccount(string $username): ?array
    {
        $this->lookups[] = $username;
        if ($username !== 'RealOwner') throw new RuntimeException('Profile Discord lookup must use the current owner account.');
        return $GLOBALS['fixtureProfileDiscord'];
    }
}

final class DiscordWebDatabase
{
    public $balances = [9 => 10]; public $links = []; public $writes = [];
    public function transaction(callable $operation)
    {
        $before = [$this->balances, $this->links, $this->writes];
        try { return $operation($this); } catch (Throwable $error) { [$this->balances, $this->links, $this->writes] = $before; throw $error; }
    }
    public function fetchOneOrFail(string $sql, array $parameters): ?array
    {
        if (strpos($sql, 'SELECT points') === 0) return isset($this->balances[$parameters[0]]) ? ['points' => $this->balances[$parameters[0]]] : null;
        foreach ($this->links as $row) {
            if (strpos($sql, 'WHERE discord_id') !== false && $row['discord_id'] === $parameters[0]) return $row;
            if (strpos($sql, 'WHERE user_id = ? OR username') !== false && ($row['user_id'] === $parameters[0] || $row['username'] === $parameters[1])) return $row;
            if (strpos($sql, 'WHERE user_id = ? AND username') !== false && $row['user_id'] === $parameters[0] && $row['username'] === $parameters[1]) return $row;
            if (strpos($sql, 'WHERE username') !== false && $row['username'] === $parameters[0]) return $row;
        }
        return null;
    }
    public function executeOrFail(string $sql, array $parameters): int
    {
        $this->writes[] = [$sql, $parameters];
        if (strpos($sql, 'INSERT INTO dbo.ZendaWeb_DISCORD_LINKS') === 0) {
            $this->links[] = array_combine(['user_id','username','discord_id','discord_username','display_name','avatar_url','linked_at','awarded_points'], $parameters);
        } elseif (strpos($sql, 'INSERT INTO dbo.ZendaWeb_VOTESHOP_POINTS') === 0) $this->balances[$parameters[0]] = 0;
        elseif (strpos($sql, 'UPDATE dbo.ZendaWeb_VOTESHOP_POINTS') === 0) $this->balances[$parameters[1]] += $parameters[0];
        else throw new RuntimeException('Unexpected Discord fixture SQL mutation.');
        return 1;
    }
}
class VoteShop
{
    public function isActive(): bool { return $GLOBALS['fixtureShopActive']; }
    public function shopTitle(): string { return 'Community Rewards'; }
    public function pointsName(): string { return 'Community Coins'; }
    public function userPoints(int $id): int { return $GLOBALS['fixtureDatabase']->balances[$id] ?? 0; }
    public function voteSites(bool $active): array { return []; }
    public function vipRewards(): array { return []; }
    public function coinRewards(): array { return []; }
    public function vipDurations(): array { return [30]; }
    public function coinMaxMultiplier(): int { return 1; }
    public function getUserVotes(...$arguments): array { return []; }
    public function getUserRedemptions(...$arguments): array { return []; }
}
final class DiscordWebShop
{
    public function currentVipStatus(string $name): array { return ['active' => false]; }
    public function accountBalances(string $name): array { return []; }
}
final class DiscordWebSocial
{
    public function state(...$arguments): array { return ['enabled' => false, 'posts' => [], 'history' => []]; }
}

$checks = 0;
function discordWebCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}
function discordWebWorker(string $target, string $scenario): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $target, $scenario], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
    if (!is_resource($process)) throw new RuntimeException('Could not start the isolated Discord controller fixture.');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
    if ($status !== 0 || $error !== '') throw new RuntimeException('Discord fixture failed: ' . $error . $output);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

if (($argv[1] ?? '') === '--worker') {
    $target = $argv[2]; $scenario = $argv[3];
    define('access', $target === 'admin' ? 'admincp' : ($target === 'callback' ? 'api' : 'index'));
    define('__BASE_URL__', 'https://fixture.invalid/');
    define('__PATH_TEMPLATE_ROOT__', dirname(__DIR__, 2) . '/templates/default/');
    define('__PATH_TEMPLATE_IMG__', 'https://fixture.invalid/template/images/');
    define('_CLMN_CHR_ACCID_', 'AccountID'); define('_TBL_CHR_', 'Character'); define('_CLMN_CHR_NAME_', 'Name');
    $_SESSION = ['valid' => true, 'userid' => 9, 'username' => 'FixtureMU', 'language_display' => 'en'];
    $_GET = []; $_POST = []; $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $GLOBALS['fixtureCsrf'] = true; $GLOBALS['fixtureShopActive'] = true;
    $GLOBALS['fixtureMessages'] = []; $GLOBALS['fixtureRequests'] = []; $GLOBALS['fixtureRedirect'] = null;
    $GLOBALS['discordWebBackend'] = new DiscordWebBackend();
    $settingsValues = ['active' => true, 'client_id' => '123456789012345678', 'client_secret' => 'fixture-client-secret',
        'redirect_uri' => 'https://fixture.invalid/api/discord/callback.php', 'reward_points' => 50];
    backend()->configuration->values = ['discordlink' => $settingsValues, 'voteshop' => ['active' => true]];
    $settings = new Settings($settingsValues);
    $GLOBALS['fixtureDatabase'] = new DiscordWebDatabase();
    $links = new Links($GLOBALS['fixtureDatabase'], $settings);
    $client = new Client($settings, static function (string $method, string $url, array $headers, string $body): array {
        $GLOBALS['fixtureRequests'][] = [$method, $url];
        if (($GLOBALS['fixtureScenario'] ?? '') === 'provider-failure') return ['status' => 503, 'body' => 'Do not display fixture-private-token.'];
        if ($url === 'https://discord.com/api/oauth2/token') return ['status' => 200, 'body' => json_encode(['access_token' => 'fixture-access-token', 'token_type' => 'Bearer', 'scope' => 'identify'])];
        if ($url === 'https://discord.com/api/v10/users/@me') return ['status' => 200, 'body' => json_encode(['id' => '987654321012345678', 'username' => 'fixture.discord', 'global_name' => 'Fixture Discord'])];
        throw new RuntimeException('The fixture forbids all other network destinations.');
    });
    $flow = new LinkFlow($settings, $client, $links);
    $limiter = new DiscordWebLimiter();
    $ledger = new VoteShop();
    $social = new DiscordWebSocial();
    // The reward screen is one gateway over the vote ledger, the social
    // campaigns and the Discord link, exactly as the deployment builds it.
    $rewards = new \ZendaMod\CommerceCore\Api\RewardsGateway(
        static function () use ($ledger): object { return $ledger; },
        static function () use ($social): object { return $social; },
        static function () use ($links): object { return $links; }
    );
    backend()->catalog->items = ['discord.settings' => $settings, 'discord.links' => $links, 'discord.flow' => $flow,
        'rate_limiter' => $limiter, 'payments.shop' => new DiscordWebShop(), 'social.rewards' => $social,
        'community.rewards' => $ledger, 'commerce.api' => commerceCoreSyntheticApi(['rewards' => $rewards]),
        'public.profiles' => new DiscordWebProfiles(), 'rankings.reader' => new NewRankings()];
    $GLOBALS['fixtureScenario'] = $scenario;
    if ($target === 'callback') {
        $flow->begin(9, 'FixtureMU');
        $_GET = ['state' => $_SESSION[LinkFlow::SESSION_KEY]['state'], 'code' => 'fixture-auth-code', 'userid' => '999', 'username' => 'Victim'];
        if ($scenario === 'anonymous') $_SESSION['valid'] = false;
        if ($scenario === 'wrong-method') $_SERVER['REQUEST_METHOD'] = 'POST';
        if ($scenario === 'wrong-account') { $_SESSION['userid'] = 10; $_SESSION['username'] = 'SecondMU'; }
        if ($scenario === 'bad-state') $_GET['state'] = str_repeat('f', 64);
        if ($scenario === 'cancelled') $_GET['error'] = '<script>cancelled</script>';
        if ($scenario === 'malformed-code') $_GET['code'] = ['nested'];
        if ($scenario === 'expired') $_SESSION[LinkFlow::SESSION_KEY]['issued_at'] = time() - LinkFlow::LIFETIME;
        if ($scenario === 'replay') $flow->complete(9, 'FixtureMU', $_GET);
        if ($scenario === 'disabled') backend()->configuration->values['voteshop']['active'] = false;
        if ($scenario === 'rate-limited') $limiter->blocked = true;
    } elseif ($target === 'start') {
        $_GET = ['tab' => 'discord', 'userid' => '999', 'username' => 'Victim'];
        $_POST = ['submit_discord_link' => '1', 'confirm_permanent' => '1', 'userid' => '999', 'username' => 'Victim'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        if ($scenario === 'csrf') $GLOBALS['fixtureCsrf'] = false;
        if ($scenario === 'unconfirmed') unset($_POST['confirm_permanent']);
        if ($scenario === 'array-confirm') $_POST['confirm_permanent'] = ['1'];
        if ($scenario === 'wrong-method') $_SERVER['REQUEST_METHOD'] = 'GET';
        if ($scenario === 'get-only') { $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET['submit_discord_link'] = '1'; $_POST = []; }
        if ($scenario === 'anonymous') $_SESSION['valid'] = false;
        if ($scenario === 'disabled') $GLOBALS['fixtureShopActive'] = false;
        if ($scenario === 'rate-limited') $limiter->blocked = true;
    } elseif ($target === 'profile') {
        $_SESSION['username'] = 'ViewerMU';
        $_GET = ['req' => 'Requested', 'account' => 'Attacker', 'username' => 'Attacker', 'discord_id' => '111111111111111111'];
        $custom = ['character_class' => [0 => ['Dark Wizard', 'DW', 'wizard.jpg', 'base_stats' => ['cmd' => 0]]]];
        $GLOBALS['fixtureProfileDiscord'] = ['discord_username' => '<img src=x onerror=alert(1)> & "name"', 'display_name' => '<script>private</script>', 'profile_url' => 'https://discord.com/users/987654321012345678'];
        if ($scenario === 'unsafe-url') $GLOBALS['fixtureProfileDiscord']['profile_url'] = 'javascript:alert(1)';
        if ($scenario === 'spoof-url') $GLOBALS['fixtureProfileDiscord']['profile_url'] = 'https://discord.com.evil.invalid/users/987654321012345678';
        if ($scenario === 'missing') $GLOBALS['fixtureProfileDiscord'] = null;
        $links = new DiscordWebLinks(); backend()->catalog->items['discord.links'] = $links;
    } elseif ($target === 'admin') {
        $_SESSION['username'] = 'owner';
        if (in_array($scenario, ['administrator', 'moderator'], true)) $_SESSION['username'] = $scenario === 'administrator' ? 'admin' : 'moderator';
        if (!in_array($scenario, ['view', 'administrator', 'moderator'], true)) {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = ['save_discord' => '1', 'discord_active' => '1', 'reward_points' => '50',
                'client_id' => '123456789012345678', 'client_secret' => '', 'callback_mode' => 'current', 'custom_callback' => ''];
        }
        if ($scenario === 'csrf') $GLOBALS['fixtureCsrf'] = false;
        if ($scenario === 'clear-secret') $_POST['clear_secret'] = '1';
        if ($scenario === 'new-secret') $_POST['client_secret'] = 'fixture-updated-secret';
        if ($scenario === 'custom-callback') { $_POST['callback_mode'] = 'custom'; $_POST['custom_callback'] = 'https://callback.fixture.invalid/api/discord/callback.php'; }
        if ($scenario === 'unsafe-callback') { $_POST['callback_mode'] = 'custom'; $_POST['custom_callback'] = 'javascript:alert(1)'; }
        if ($scenario === 'homepage-callback') { $_POST['callback_mode'] = 'custom'; $_POST['custom_callback'] = 'https://fixture.invalid/'; }
        if ($scenario === 'invalid-reward') $_POST['reward_points'] = '0';
        if ($scenario === 'invalid-client') $_POST['client_id'] = '12345; DROP TABLE';
        if ($scenario === 'array-secret') $_POST['client_secret'] = ['nested'];
        if ($scenario === 'disabled') $_POST['discord_active'] = '0';
        if (in_array($scenario, ['admin-save', 'moderator-save'], true)) $_SESSION['username'] = $scenario === 'admin-save' ? 'admin' : 'moderator';
    }
    ob_start();
    register_shutdown_function(static function () use ($links, $limiter): void {
        $html = ob_get_clean();
        echo json_encode(['code' => http_response_code(), 'html' => $html, 'messages' => $GLOBALS['fixtureMessages'],
            'notice' => $_SESSION['discord_link_notice'] ?? null, 'pending' => $_SESSION[LinkFlow::SESSION_KEY] ?? null,
            'links' => $GLOBALS['fixtureDatabase']->links, 'balances' => $GLOBALS['fixtureDatabase']->balances,
            'dbWrites' => $GLOBALS['fixtureDatabase']->writes, 'network' => $GLOBALS['fixtureRequests'],
            'configuration' => backend()->configuration->values, 'configWrites' => backend()->configuration->writes,
            'configReads' => backend()->configuration->reads,
            'limit' => $limiter->calls, 'redirect' => $GLOBALS['fixtureRedirect'],
            'profileQueries' => Connection::$queries, 'profileLookups' => $links instanceof DiscordWebLinks ? $links->lookups : []], JSON_THROW_ON_ERROR);
    });
    if ($target === 'profile') require dirname(__DIR__, 2) . '/modules/profile/player.php';
    elseif ($target === 'callback') require dirname(__DIR__, 2) . '/includes/discord/callback.php';
    elseif ($target === 'start') require dirname(__DIR__, 2) . '/modules/usercp/voteshop.php';
    elseif ($target === 'admin') require dirname(__DIR__, 2) . '/admincp/modules/discordlink.php';
    else throw new RuntimeException('Unknown fixture controller.');
    exit;
}

$started = discordWebWorker('start', 'success');
discordWebCheck($started['code'] === 303 && is_array($started['pending']), 'A confirmed protected POST begins a Discord authorization redirect.');
discordWebCheck($started['pending']['user_id'] === 9 && $started['pending']['username'] === 'FixtureMU', 'Authorization belongs to the current authenticated MU account, ignoring submitted identity fields.');
discordWebCheck($started['network'] === [] && $started['dbWrites'] === [], 'Beginning authorization never grants points or contacts Discord before consent.');
discordWebCheck(($started['limit'][0][1] ?? 0) === 10 && ($started['limit'][0][2] ?? 0) === 600, 'Starting authorization applies the account request limit.');
foreach (['csrf', 'unconfirmed', 'array-confirm', 'wrong-method', 'get-only', 'anonymous', 'disabled', 'rate-limited'] as $scenario) {
    $result = discordWebWorker('start', $scenario);
    discordWebCheck($result['pending'] === null && $result['network'] === [] && $result['dbWrites'] === [], 'The actual start controller rejects ' . $scenario . ' before authorization or rewards.');
}

$completed = discordWebWorker('callback', 'success');
discordWebCheck($completed['code'] === 303 && ($completed['notice']['type'] ?? '') === 'success', 'A verified callback returns a success notice through a redirect.');
discordWebCheck(count($completed['links']) === 1 && $completed['links'][0]['user_id'] === 9 && $completed['links'][0]['username'] === 'FixtureMU', 'A callback links the current session account, ignoring query identity overrides.');
discordWebCheck($completed['links'][0]['discord_id'] === '987654321012345678' && $completed['balances'][9] === 60 && !isset($completed['balances'][999]), 'Only the verified Discord identity is linked and the current account receives its fifty-point reward.');
discordWebCheck($completed['pending'] === null && count($completed['network']) === 2, 'Successful authorization consumes its nonce and verifies identity using only the injected transport.');
discordWebCheck(($completed['limit'][0][1] ?? 0) === 20 && ($completed['limit'][0][2] ?? 0) === 600, 'The callback controller applies its account request limit.');
foreach (['anonymous', 'wrong-method', 'wrong-account', 'bad-state', 'cancelled', 'malformed-code', 'expired', 'disabled', 'rate-limited'] as $scenario) {
    $result = discordWebWorker('callback', $scenario);
    discordWebCheck($result['links'] === [] && $result['balances'][9] === 10 && $result['dbWrites'] === [] && $result['network'] === [],
        'The actual callback rejects ' . $scenario . ' without external verification, links or rewards.');
    if ($scenario === 'wrong-method') discordWebCheck($result['code'] === 405, 'The OAuth callback rejects non-GET requests.');
}
$failedProvider = discordWebWorker('callback', 'provider-failure');
discordWebCheck($failedProvider['links'] === [] && $failedProvider['balances'][9] === 10 && $failedProvider['pending'] === null,
    'A provider failure consumes the attempted nonce without creating a link or reward.');
discordWebCheck(($failedProvider['notice']['type'] ?? '') === 'error' && strpos($failedProvider['notice']['message'], 'fixture-private-token') === false,
    'Provider failure details never appear in the public notice.');
$replayed = discordWebWorker('callback', 'replay');
discordWebCheck(count($replayed['links']) === 1 && $replayed['balances'][9] === 60 && count($replayed['network']) === 2 && ($replayed['notice']['type'] ?? '') === 'error',
    'Replaying a completed callback cannot link or reward twice.');

foreach (['safe', 'unsafe-url', 'spoof-url', 'missing'] as $scenario) {
    $result = discordWebWorker('profile', $scenario);
    discordWebCheck(count($result['profileQueries']) === 1 && $result['profileQueries'][0][1] === ['CacheChar'] && $result['profileLookups'] === ['RealOwner'],
        'Public Discord lookup resolves the current owner of the canonical cached character: ' . $scenario);
    $document = new DOMDocument(); $previous = libxml_use_internal_errors(true); $document->loadHTML('<meta charset="utf-8">' . $result['html']); libxml_clear_errors(); libxml_use_internal_errors($previous); $dom = new DOMXPath($document);
    discordWebCheck($dom->query('//script | //img[@onerror]')->length === 0 && strpos($result['html'], 'RealOwner') === false && strpos($result['html'], 'ViewerMU') === false,
        'Discord profile data is escaped and does not expose owner or viewer account names: ' . $scenario);
    $badge = $dom->query('//*[contains(concat(" ",normalize-space(@class)," ")," pp-discord-identity ")]');
    if ($scenario === 'missing') discordWebCheck($badge->length === 0, 'Unlinked character owners have no Discord badge.');
    else {
        discordWebCheck($badge->length === 1 && strpos($badge->item(0)->textContent, '<img src=x onerror=alert(1)>') !== false, 'Verified Discord usernames render as literal public text.');
        discordWebCheck($dom->query('//a[starts-with(@href,"https://discord.com/users/") and @target="_blank" and @rel="noopener noreferrer"]')->length === ($scenario === 'safe' ? 1 : 0),
            'Only a verified Discord user destination receives a clickable profile link: ' . $scenario);
    }
}
foreach (['GET', 'POST', 'HEAD'] as $method) {
    discordWebCheck(AdminPolicy::allows(['owner' => 100, 'admin' => 50, 'moderator' => 1], 'owner', 'discordlink', $method) &&
        !AdminPolicy::allows(['owner' => 100, 'admin' => 50, 'moderator' => 1], 'admin', 'discordlink', $method) &&
        !AdminPolicy::allows(['owner' => 100, 'admin' => 50, 'moderator' => 1], 'moderator', 'discordlink', $method),
        'Central AdminCP policy restricts Discord credentials to owners for ' . $method . '.');
}
$ownerView = discordWebWorker('admin', 'view');
discordWebCheck(strpos($ownerView['html'], 'fixture-client-secret') === false && $ownerView['configWrites'] === [], 'The owner configuration page hides stored secrets and does not change configuration when viewed.');
$document = new DOMDocument(); $previous = libxml_use_internal_errors(true); $document->loadHTML($ownerView['html']); libxml_clear_errors(); libxml_use_internal_errors($previous); $dom = new DOMXPath($document);
discordWebCheck($dom->query('//input[@name="client_secret" and @type="password" and (not(@value) or @value="")]')->length === 1 &&
    $dom->query('//form//input[@name="csrf_token"]')->length === 1, 'The actual owner form provides an empty password field and a protected save form.');
foreach (['administrator', 'moderator', 'admin-save', 'moderator-save'] as $scenario) {
    $result = discordWebWorker('admin', $scenario);
    discordWebCheck($result['code'] === 403 && $result['configWrites'] === [] && $result['configReads'] === [] && strpos($result['html'], 'name="client_secret"') === false,
        'The credential controller denies ' . $scenario . ' before rendering or saving credentials.');
}
$saved = discordWebWorker('admin', 'save');
discordWebCheck(count($saved['configWrites']) === 1 && $saved['configuration']['discordlink']['client_secret'] === 'fixture-client-secret',
    'A blank submitted client secret preserves the stored credential.');
discordWebCheck($saved['configuration']['discordlink']['redirect_uri'] === 'https://fixture.invalid/api/discord/callback.php' && $saved['configuration']['discordlink']['reward_points'] === 50,
    'The selected current callback and default one-time reward save as valid settings.');
$cleared = discordWebWorker('admin', 'clear-secret');
discordWebCheck(count($cleared['configWrites']) === 1 && $cleared['configuration']['discordlink']['client_secret'] === '', 'The explicit clear control removes the stored secret.');
$newSecret = discordWebWorker('admin', 'new-secret');
discordWebCheck($newSecret['configuration']['discordlink']['client_secret'] === 'fixture-updated-secret' && strpos($newSecret['html'], 'fixture-updated-secret') === false,
    'An updated secret is saved without being redisplayed in the owner interface.');
$customCallback = discordWebWorker('admin', 'custom-callback');
discordWebCheck($customCallback['configuration']['discordlink']['redirect_uri'] === 'https://callback.fixture.invalid/api/discord/callback.php', 'Owners can save a valid custom registered callback destination.');
foreach (['csrf', 'unsafe-callback', 'homepage-callback', 'invalid-reward', 'invalid-client', 'array-secret'] as $scenario) {
    $result = discordWebWorker('admin', $scenario);
    discordWebCheck($result['configWrites'] === [] && $result['configuration']['discordlink']['client_secret'] === 'fixture-client-secret',
        'The real owner controller rejects ' . $scenario . ' without changing settings or credentials.');
}
$disabled = discordWebWorker('admin', 'disabled');
discordWebCheck(count($disabled['configWrites']) === 1 && $disabled['configuration']['discordlink']['active'] === false && $disabled['configuration']['discordlink']['client_secret'] === 'fixture-client-secret',
    'Disabling new Discord links preserves existing owner settings and credentials.');

// Real API routing uses an isolated repository and injected in-memory services.
$temporary = __DIR__ . '/runtime-discord-web-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($temporary . '/includes/config', 0700, true);
try {
    $repository = new Repository($temporary . '/includes/config');
    $repository->save('webengine', ['webengine_cms_installed' => true, 'system_active' => true, 'admins' => []]);
    $repository->save('backend', ['api' => ['requests_per_minute' => 10000]]);
    $repository->save('voteshop', ['active' => true]);
    $settings = new Settings(['active' => true, 'client_id' => '123456789012345678', 'client_secret' => 'fixture-client-secret',
        'redirect_uri' => 'https://fixture.invalid/api/discord/callback.php', 'reward_points' => 50]);
    $database = new DiscordWebDatabase(); $links = new Links($database, $settings);
    $client = new Client($settings, static function (): array { throw new RuntimeException('API start/state must never contact Discord.'); });
    $flow = new LinkFlow($settings, $client, $links);
    $limiter = new DiscordWebLimiter();
    $kernel = new Kernel($temporary, $repository);
    $kernel->services()->replace('discord.links', static function () use ($links) { return $links; });
    $kernel->services()->replace('discord.flow', static function () use ($flow) { return $flow; });
    $kernel->services()->replace('rate_limiter', static function () use ($limiter) { return $limiter; });
    $_SESSION = [];
    discordWebCheck($kernel->handle(new Request('GET', '/me/discord-link'))->status === 401, 'Anonymous API clients cannot inspect a Discord link.');
    $_SESSION = ['valid' => true, 'userid' => 9, 'username' => 'FixtureMU', 'timeout' => time(), 'csrf_token' => str_repeat('c', 64)];
    discordWebCheck($kernel->handle(new Request('POST', '/me/discord-link/start', ['confirm_permanent' => true]))->status === 419,
        'The API start route rejects missing CSRF before creating authorization state.');
    $headers = ['X-CSRF-Token' => str_repeat('c', 64)];
    discordWebCheck($kernel->handle(new Request('POST', '/me/discord-link/start', ['confirm_permanent' => false], $headers))->status === 422 && !isset($_SESSION[LinkFlow::SESSION_KEY]),
        'The API requires explicit permanent-link confirmation before authorization.');
    $response = $kernel->handle(new Request('POST', '/me/discord-link/start', ['confirm_permanent' => true, 'userid' => 999, 'username' => 'Victim'], $headers));
    discordWebCheck($response->status === 200 && $_SESSION[LinkFlow::SESSION_KEY]['user_id'] === 9 && $_SESSION[LinkFlow::SESSION_KEY]['username'] === 'FixtureMU',
        'The API authorization route owns the current session account rather than submitted identity fields.');
    parse_str((string)parse_url($response->payload['data']['authorization_url'], PHP_URL_QUERY), $authorization);
    discordWebCheck(strpos($response->payload['data']['authorization_url'], 'https://discord.com/oauth2/authorize?') === 0 && $authorization['scope'] === 'identify' &&
        $authorization['state'] === $_SESSION[LinkFlow::SESSION_KEY]['state'], 'The API returns an official Discord identity authorization URL with the bound nonce.');
    $response = $kernel->handle(new Request('GET', '/me/discord-link'));
    discordWebCheck($response->status === 200 && $response->payload['data']['reward_points'] === 50 &&
        strpos(json_encode($response->payload), 'fixture-client-secret') === false, 'The private link API reports its reward without exposing application credentials.');
    foreach (['POST' => '/me/discord-link/unlink', 'DELETE' => '/me/discord-link', 'PUT' => '/me/discord-link', 'PATCH' => '/me/discord-link'] as $method => $path) {
        $response = $kernel->handle(new Request($method, $path, [], $headers));
        discordWebCheck(in_array($response->status, [404, 405], true) && $database->links === [] && $database->writes === [],
            'No API route supports unlinking or replacing a permanent Discord identity: ' . $method . '.');
    }
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($temporary);
}
echo "PASS: $checks Discord web controller, owner configuration and profile checks. Synthetic accounts, configuration and provider transport only.\n";

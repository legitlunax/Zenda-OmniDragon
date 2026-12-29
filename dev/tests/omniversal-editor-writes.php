<?php
declare(strict_types=1);
/**
 * Regression checks for the OmniDragon Editor write paths and the AdminCP
 * command dispatch.
 *
 * Pure CLI fixture: no database, HTTP, file or log writes. The storage, the
 * editor and the character service are doubles that only record what they were
 * asked to do.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Omniversal\CharactersInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerEditorInterface;
use WebEngine\Backend\Omniversal\PlayerStorageInterface;
use WebEngine\Backend\Omniversal\PlayerVisual;

$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';
require $root . '/admincp/inc/configuration.php';
define('access', 'admincp');

$checks = 0;
function editorCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}

/** The bytes a stored item keeps. They are not valid UTF-8. */
function editorRawBytes(): string
{
    return hex2bin('00c7460000006502051008ffffffffff');
}

/** A storage double that answers with the shape the real authority answers. */
final class EditorStorageDouble implements PlayerStorageInterface
{
    public array $calls = [];
    public function containers(): array { return ['inventory', 'warehouse', 'ext_warehouse']; }
    public function readiness(string $container): array { return ['status' => 'ready', 'reason' => '', 'read_ready' => true, 'write_ready' => true, 'table' => 'warehouse']; }
    public function read(string $container, string $account, string $character = '', int $vault = 1): ?array { return null; }
    public function items(?array $container): array { return []; }
    public function writable(?array $container): bool { return true; }
    public function refusal(?array $container): ?string { return null; }
    public function insert(string $account, string $container, string $character, int $vault, $item, ?int $slot): array
    {
        $this->calls[] = ['insert', $account, $container, $character, $vault, $slot];
        return ['inserted' => true, 'container_type' => $container, 'slot' => $slot ?? 0,
            'item' => ['group' => 1, 'index' => 0, 'level' => 8, 'durability' => 70, 'serial' => '101',
                'sockets' => [255, 255, 255, 255, 255], 'raw' => editorRawBytes()]];
    }
    public function replace(string $account, string $container, string $character, int $vault, int $slot, $item): array
    {
        $this->calls[] = ['replace', $account, $container, $character, $vault, $slot];
        return ['replaced' => true, 'container_type' => $container, 'slot' => $slot,
            'item' => ['group' => 1, 'index' => 0, 'level' => 8, 'serial' => '101',
                'sockets' => [255, 255, 255, 255, 255], 'raw' => editorRawBytes()]];
    }
    public function remove(string $account, string $container, string $character, int $vault, int $slot, ?string $serial): array
    {
        $this->calls[] = ['remove', $account, $container, $character, $vault, $slot];
        return ['removed' => true, 'container_type' => $container, 'slot' => $slot,
            'raw_binary' => editorRawBytes()];
    }
    public function move(string $account, string $container, string $character, int $vault, int $slot, string $targetContainer, string $targetCharacter, int $targetVault, ?int $targetSlot): array
    {
        $this->calls[] = ['move', $account, $container, $character, $vault, $slot];
        return ['moved' => true, 'container_type' => $container, 'slot' => $slot,
            'item' => ['group' => 1, 'index' => 0, 'serial' => '101', 'raw' => editorRawBytes()]];
    }
}

/** The administration editor double. It records every save. */
final class EditorPlayerEditorDouble implements PlayerEditorInterface
{
    public array $saves = [];
    public array $groups = [];
    public function columns(string $table, bool $account = false): array { return []; }
    public function fields(string $group): array { return []; }
    public function classes(): array { return [0 => 'Dark Knight', 16 => 'Dark Wizard']; }
    public function classChangeOptions(): array { return [0 => 'Dark Knight', 16 => 'Dark Wizard']; }
    public function classChangeRequiresEmptyInventory(): bool { return true; }
    public function vipRanks(): array { return []; }
    public function account(string $name, bool $lock = false): array { return ['name' => $name]; }
    public function group(string $group, string $account, string $name = '', bool $lock = false): array
    {
        $this->groups[] = $group;
        return ['fields' => ['class' => ['column' => 'Class', 'label' => 'Class']],
            'row' => ['Class' => '0'], 'version' => 'fixture-version'];
    }
    public function characters(string $account): array { return [['Name' => 'Hero', 'Class' => 0, 'Level' => 10]]; }
    public function characterOwner(string $name): string { return 'Fixture'; }
    public function currencies(): array { return []; }
    public function connection(string $account): ?array { return null; }
    public function password(string $account, string $password): void {}
    public function save(string $account, string $name, string $group, array $input, string $version): string
    {
        $this->saves[] = ['account' => $account, 'name' => $name, 'group' => $group, 'input' => $input, 'version' => $version];
        return (string)($input['new_name'] ?? $name);
    }
}

/** The character service double. It records every panel command. */
final class EditorCharactersDouble implements CharactersInterface
{
    public array $calls = [];
    public function service(string $account, int $userId, string $name, string $action, array $input, string $requestId): string
    {
        $this->calls[] = ['account' => $account, 'action' => $action, 'input' => $input, 'request_id' => $requestId];
        return 'Character action applied.';
    }
    public function panel(string $account): array { return []; }
    public function classes(): array { return [0 => 'Dark Knight', 16 => 'Dark Wizard']; }
    public function classChangeRequiresEmptyInventory(): bool { return true; }
    public function marketBrowse(string $account, string $query = '', int $page = 1, array $filters = []): array { return []; }
    public function marketOwned(string $account): array { return []; }
    public function marketPurchases(string $account): array { return []; }
    public function marketListing(string $account, string $name): ?array { return null; }
    public function marketList(string $account, string $name, $price, string $request): int { return 1; }
    public function marketCancel(string $account, $id): void {}
    public function marketBuy(string $buyer, $id, bool $confirmed): string { return ''; }
}

$storage = new EditorStorageDouble();
$editor = new EditorPlayerEditorDouble();
$characters = new EditorCharactersDouble();

$commerce = static function () {
    return new class {
        public function tooltip() {
            return new class {
                public function buildPayload(array $item): array
                {
                    return ['title' => ['name' => 'Synthetic item', 'text' => 'Synthetic item'],
                        'image' => '', 'html' => '', 'dimensions' => ['width' => 1, 'height' => 1]];
                }
            };
        }
    };
};

$never = static fn() => null;
$args = array_fill(0, 42, null);
$args[0] = static fn() => $never;
$args[1] = static fn() => $never;
$args[15] = static fn() => $storage;
$args[19] = static fn() => $editor;
$args[24] = static fn() => new PlayerVisual(new OmniversalSdk(...$args), $commerce);
$args[26] = static fn() => $characters;
$sdk = new OmniversalSdk(...$args);
$visual = new PlayerVisual($sdk, $commerce);

// ---------------------------------------------------------------------
// 1. A written item answers with a payload the API can encode.
// ---------------------------------------------------------------------
$inserted = $visual->mutate('item/mutate', [
    'action' => 'insert', 'account' => 'Fixture', 'character' => 'Hero',
    'target' => 'inventory', 'item' => ['group' => 1, 'index' => 0, 'level' => 8],
]);
editorCheck(is_array($inserted) && isset($inserted['result']), 'The insert answers with a result.');
$encoded = json_encode($inserted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
editorCheck(is_string($encoded), 'The insert answer is encodable as JSON.');
editorCheck(!isset($inserted['result']['item']['raw']), 'The insert answer carries no raw item bytes.');
editorCheck(($inserted['result']['item']['raw_hex'] ?? '') === strtoupper(bin2hex(editorRawBytes())), 'The insert answer publishes the bytes as hexadecimal.');
editorCheck($inserted['result']['slot'] === 0, 'The insert answer keeps the slot.');

$replaced = $visual->mutate('item/mutate', [
    'action' => 'update', 'account' => 'Fixture', 'character' => 'Hero',
    'target' => 'warehouse', 'slot' => 4, 'item' => ['group' => 1, 'index' => 0, 'level' => 8],
]);
editorCheck(is_string(json_encode($replaced, JSON_THROW_ON_ERROR)), 'The replacement answer is encodable as JSON.');
editorCheck(!isset($replaced['result']['item']['raw']), 'The replacement answer carries no raw item bytes.');

$removed = $visual->mutate('item/mutate', [
    'action' => 'delete', 'account' => 'Fixture', 'character' => 'Hero',
    'target' => 'inventory', 'slot' => 2, 'serial' => '101',
]);
editorCheck(is_string(json_encode($removed, JSON_THROW_ON_ERROR)), 'The removal answer is encodable as JSON.');
editorCheck(!isset($removed['result']['raw_binary']), 'The removal answer carries no raw bytes.');

editorCheck(count($storage->calls) === 3, 'Every write reached the storage authority.');

// ---------------------------------------------------------------------
// 2. An answer that cannot be encoded fails closed with a JSON error.
// ---------------------------------------------------------------------
$unencodable = new Response(['data' => ['item' => ['raw' => editorRawBytes()]]]);
ob_start();
$raised = false;
try { $unencodable->send(str_repeat('a', 16)); }
catch (Throwable $error) { $raised = true; }
$body = (string)ob_get_clean();
editorCheck(!$raised, 'An unencodable answer never raises out of the response.');
editorCheck(strpos($body, '"error"') !== false, 'An unencodable answer is a JSON error.');
editorCheck(json_decode($body, true) !== null, 'The error body is readable JSON.');

// ---------------------------------------------------------------------
// 3. The workspace changes a race and a name as the administration
//    editor, never as the character panel.
// ---------------------------------------------------------------------
$classChange = $visual->mutate('character/action', [
    'account' => 'Fixture', 'character' => 'Hero', 'action' => 'class_change',
    'params' => ['class' => '16', 'reset_class_progress' => '1'],
]);
editorCheck(count($editor->saves) === 1, 'A race change reaches the administration editor.');
editorCheck($editor->saves[0]['group'] === 'identity', 'The race change is an identity edit.');
editorCheck($editor->saves[0]['input']['class'] === '16', 'The race change carries the class.');
editorCheck($editor->saves[0]['input']['reset_class_progress'] === '1', 'The race change carries the progression confirmation.');
editorCheck($characters->calls === [], 'A race change never asks the character panel.');

$rename = $visual->mutate('character/action', [
    'account' => 'Fixture', 'character' => 'Hero', 'action' => 'rename',
    'params' => ['new_name' => 'Renamed'],
]);
editorCheck(count($editor->saves) === 2, 'A rename reaches the administration editor.');
editorCheck($editor->saves[1]['group'] === 'identity', 'The rename is an identity edit.');
editorCheck($editor->saves[1]['input']['new_name'] === 'Renamed', 'The rename carries the name.');
editorCheck($editor->saves[1]['input']['class'] === '0', 'The rename keeps the race the character has.');
editorCheck($characters->calls === [], 'A rename never asks the character panel.');

// ---------------------------------------------------------------------
// 4. The panel keeps the operations only it owns, with the request
//    identity its replay protection accepts.
// ---------------------------------------------------------------------
$visual->mutate('character/action', [
    'account' => 'Fixture', 'character' => 'Hero', 'action' => 'unstick', 'params' => [],
]);
editorCheck(count($characters->calls) === 1, 'The panel keeps the operations it owns.');
editorCheck($characters->calls[0]['action'] === 'unstick', 'The workspace speaks the panel vocabulary.');
editorCheck((bool)preg_match('/^[a-f0-9]{48}$/D', $characters->calls[0]['request_id']), 'The request identity is the one the panel accepts.');

$visual->mutate('character/action', [
    'account' => 'Fixture', 'character' => 'Hero', 'action' => 'clear_pk',
    'params' => [], 'request_id' => 'not-a-panel-identity',
]);
editorCheck((bool)preg_match('/^[a-f0-9]{48}$/D', $characters->calls[1]['request_id']), 'A refused request identity is replaced by one the panel accepts.');

// ---------------------------------------------------------------------
// 5. The AdminCP dispatches its commands through a booted API router.
// ---------------------------------------------------------------------
$adminDispatchers = [
    'admincp/inc/ranking-settings.php' => '/admin/ranking-settings',
    'admincp/modules/mconfig/news.php' => '/admin/news-settings',
    'admincp/modules/mconfig/email.php' => '/admin/email-settings',
    'admincp/modules/mconfig/downloads.php' => '/admin/download-settings',
    'admincp/modules/website_settings.php' => '/admin/website-settings',
];
foreach ($adminDispatchers as $file => $route) {
    $source = (string)file_get_contents($root . '/' . $file);
    $boot = strpos($source, 'bootApi()');
    $dispatch = strpos($source, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT', '" . $route . "'");
    if ($dispatch === false) {
        $dispatch = strpos($source, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT','" . $route . "'");
    }
    editorCheck($boot !== false && $dispatch !== false && $boot < $dispatch, 'The ' . $file . ' screen boots the API before it dispatches.');
    // The API refuses a mutating command that does not present the CSRF token
    // of the session the form was signed with.
    editorCheck(strpos($source, 'admincfg_csrf_headers()') !== false, 'The ' . $file . ' screen presents the session token to the command boundary.');
    // The API binds an administration command to the address the session is
    // bound to. A command that carries another address reads as a changed
    // network and ends the elevation, so the administrator has to unlock the
    // workspace again for every change.
    editorCheck(strpos($source, 'admincfg_client_ip()') !== false, 'The ' . $file . ' screen presents the bound client address to the command boundary.');
}
$guardSource = (string)file_get_contents($root . '/includes/backend/src/Security/SessionIdentity.php');
editorCheck(strpos($guardSource, 'x-csrf-token') !== false, 'The API refuses a mutating command without the session token.');
editorCheck(strpos($guardSource, 'Administrator session must be renewed.') !== false, 'The API ends the elevation when the bound address does not match.');

$configurationSource = (string)file_get_contents($root . '/admincp/inc/configuration.php');
editorCheck(strpos($configurationSource, 'function admincfg_client_ip()') !== false, 'The workspace publishes the address its session is bound to.');
editorCheck(strpos($configurationSource, 'normalizeProxy') !== false, 'The bound address is resolved the way the API resolves it.');
editorCheck(strpos($configurationSource, "['REMOTE_ADDR']") !== false, 'The bound address is the one the browser used.');

// ---------------------------------------------------------------------
// 6. The currency mappings screen reads the configured balances.
// ---------------------------------------------------------------------
$currencyTemplate = (string)file_get_contents($root . '/admincp/modules/commerce_core/currencies.php');
editorCheck(strpos($currencyTemplate, 'backend_currencies') !== false, 'The currency screen reads the configured balances.');
editorCheck(strpos($currencyTemplate, 'new_currency_credit_id') !== false, 'The currency screen offers the configured balances to map.');

$workspaceSource = (string)file_get_contents($root . '/includes/backend/src/Commerce/Admin/Workspace.php');
editorCheck(strpos($workspaceSource, "\$data['backend_currencies']=\$this->backendCurrencies();") !== false, 'The workspace publishes the configured balances to the screen.');

// ---------------------------------------------------------------------
// 7. The class picker offers the classes the administration editor accepts.
// ---------------------------------------------------------------------
$snapshot = $visual->read('snapshot', ['type' => 'character-fields', 'account' => 'Fixture', 'character' => 'Hero']);
editorCheck(isset($snapshot['extended']->class_change_classes), 'The character snapshot publishes the classes a race change accepts.');
editorCheck($snapshot['extended']->class_change_classes === [0 => 'Dark Knight', 16 => 'Dark Wizard'], 'The published classes are the ones the administration editor accepts.');
$editorJs = (string)file_get_contents($root . '/admincp/js/omnidragon-editor.js');
editorCheck(strpos($editorJs, 'ext.class_change_classes') !== false, 'The class picker offers the published classes.');
editorCheck(strpos($editorJs, "reset_class_progress: '1'") !== false, 'The race change confirms the progression reset.');

// ---------------------------------------------------------------------
// 8. The rename discovers its foreign keys with a statement SQL Server accepts.
// ---------------------------------------------------------------------
$editorSource = (string)file_get_contents($root . '/includes/backend/src/Omniversal/PlayerEditor.php');
editorCheck(strpos($editorSource, 'AS [cascade]') !== false, 'The foreign key query quotes the reserved cascade alias.');
editorCheck(strpos($editorSource, 'AS cascade FROM sys.foreign_key_columns') === false, 'The foreign key query never names a reserved word as an alias.');

// ---------------------------------------------------------------------
// 10. The elevation never rotates the session identity.
// ---------------------------------------------------------------------
use WebEngine\Backend\Security\AdminElevation;

$_SESSION = ['valid' => true, 'username' => 'owner', 'admincp_verified_at' => 10000,
    'admincp_verified_user' => 'owner', 'admincp_rotated' => true, 'admincp_bound_ip' => '192.0.2.1'];
AdminElevation::clear();
editorCheck(!AdminElevation::valid($_SESSION, 10001), 'Ending the elevation ends the authorization.');
editorCheck(($_SESSION['valid'] ?? null) === true, 'Ending the elevation preserves the player login.');
editorCheck(isset($_SESSION['admincp_rotated'], $_SESSION['admincp_bound_ip']), 'Ending the elevation keeps the session identity and its binding.');
AdminElevation::clearBinding();
editorCheck(!isset($_SESSION['admincp_rotated'], $_SESSION['admincp_bound_ip']), 'A new identity forgets the administrative binding.');

$elevationSource = (string)file_get_contents($root . '/includes/backend/src/Security/AdminElevation.php');
$grantStart = (int)strpos($elevationSource, 'public static function grant');
$grantBody = $grantStart === false ? '' : substr($elevationSource, $grantStart, 1400);
editorCheck(strpos($grantBody, 'session_regenerate_id') === false, 'The password confirmation never rotates the session identity.');
editorCheck(strpos((string)file_get_contents($root . '/includes/backend/src/Security/Session.php'), 'AdminElevation::clearBinding();') !== false, 'A new login forgets the previous administrative binding.');
editorCheck(strpos((string)file_get_contents($root . '/includes/backend/src/Security/SessionIdentity.php'), 'AdminElevation::clearBinding();') !== false, 'A changed address ends the elevation and the binding it belongs to.');

// ---------------------------------------------------------------------
// 11. An editor answers on the record it is editing.
// ---------------------------------------------------------------------
$battlepassSource = (string)file_get_contents($root . '/admincp/modules/commerce_core/battlepass.php');
editorCheck(strpos($battlepassSource, "\$bpTierQuery = '&edit_tier='") !== false, 'The tier editor knows the tier it is editing.');
editorCheck(strpos($battlepassSource, "\$commerceUrl('battlepass') . \$bpTierQuery") !== false, 'The tier form answers on the tier it is editing.');
editorCheck(strpos($battlepassSource, "\$bpTierQuery . '&battlepass_preview=1'") !== false, 'The tier preview asks on the tier it is editing.');
$creditsSource = (string)file_get_contents($root . '/admincp/modules/creditsconfigs.php');
editorCheck(strpos($creditsSource, "admincp_base('creditsconfigs&edit='") !== false, 'The currency editor answers on the currency it is editing.');

// ---------------------------------------------------------------------
// 12. A trusted proxy reports the client address the session binds to.
// ---------------------------------------------------------------------
$fixtureDirectory = sys_get_temp_dir() . '/omnidragon-proxy-fixture-' . bin2hex(random_bytes(4));
@mkdir($fixtureDirectory, 0777, true);
try {
    $repository = new \WebEngine\Backend\Config\Repository($fixtureDirectory);
    $repository->save('backend', ['security' => ['trusted_proxies' => ['10.0.0.5']]]);
    $proxyKernel = new \WebEngine\Backend\Kernel($root, $repository);
    $proxied = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9, 10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https'];
    editorCheck($proxyKernel->normalizeProxy($proxied)['REMOTE_ADDR'] === '203.0.113.9', 'A trusted proxy reports the client address from the forwarded chain.');
    editorCheck($proxyKernel->normalizeProxy($proxied)['HTTPS'] === 'on', 'A trusted proxy reports the HTTPS status.');
    $forged = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 203.0.113.9, 10.0.0.5'];
    editorCheck($proxyKernel->normalizeProxy($forged)['REMOTE_ADDR'] === '203.0.113.9', 'The forwarded chain is read from the right, so a client cannot forge its address.');
    $untrusted = ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'];
    editorCheck($proxyKernel->normalizeProxy($untrusted)['REMOTE_ADDR'] === '198.51.100.7', 'An untrusted peer may not forward a client address.');
} finally {
    foreach (glob($fixtureDirectory . '/*') as $path) { if (is_dir($path)) { foreach (glob($path . '/*') as $inner) unlink($inner); rmdir($path); } else unlink($path); }
    @rmdir($fixtureDirectory);
}

// ---------------------------------------------------------------------
// 13. The battle pass publishes a currency name, not a reference, and the
//     page speaks the catalog.
// ---------------------------------------------------------------------
$serviceSource = (string)file_get_contents($root . '/includes/backend/src/Commerce/Domain/BattlePass/BattlePassService.php');
editorCheck(strpos($serviceSource, "\$norm['currency_title'] = \$currencyTitle;") !== false, 'A currency reward publishes the name of its balance.');
editorCheck(strpos($serviceSource, 'private function currencyTitleFor(') !== false, 'The pass resolves a currency reference to its published name.');

$catalogs = [];
foreach (['en', 'es'] as $locale) {
    $path = $root . '/includes/languages/' . $locale . '/interface.json';
    $decoded = json_decode((string)file_get_contents($path), true);
    editorCheck(is_array($decoded) && isset($decoded['battlepass']) && is_array($decoded['battlepass']), 'The ' . $locale . ' catalog publishes the battle pass phrases.');
    $catalogs[$locale] = array_keys((array)($decoded['battlepass'] ?? []));
}
editorCheck($catalogs['en'] === $catalogs['es'], 'Every battle pass phrase exists in both catalogs.');
editorCheck(count($catalogs['en']) > 100, 'The battle pass phrases cover the page.');

$pageSource = (string)file_get_contents($root . '/templates/default/inc/battlepass.php');
editorCheck(strpos($pageSource, "Catalog::runtime()->group('battlepass')") !== false, 'The battle pass page reads its phrases from the catalog.');
editorCheck(strpos($pageSource, "\$bpPayload['phrases'] = \$battlePassPhrases;") !== false, 'The page publishes its phrases to the interface.');
$interfaceSource = (string)file_get_contents($root . '/templates/default/js/battlepass.js');
editorCheck(strpos($interfaceSource, 'function t(key, fallback, replace)') !== false, 'The interface reads the phrases the page publishes.');
editorCheck(strpos($interfaceSource, "currencyTitle: String(raw.currency_title || raw.currency_code || '')") !== false, 'The reward rail carries the name of the balance.');

// The rail browses by hand: hold it and move left or right.
editorCheck(strpos($interfaceSource, "railEl.addEventListener('pointerdown'") !== false, 'The reward rail answers a held pointer.');
editorCheck(strpos($interfaceSource, "railEl.scrollLeft = railDrag.scroll - delta") !== false, 'The held rail follows the pointer.');
editorCheck(strpos($interfaceSource, "if (Math.abs(railEl.scrollLeft - before) > 2) railDragged = true;") !== false, 'Only a browse that moved the rail swallows the click that follows.');
$railStyle = (string)file_get_contents($root . '/templates/default/css/battlepass.css');
editorCheck(strpos($railStyle, '.bp-reward-rail.is-dragging') !== false, 'The rail shows that it is being held.');
// A held rail must never take the reward's own click away.
editorCheck(strpos($railStyle, '.bp-reward-rail.is-dragging .tier-reward') === false, 'A held rail never disables a reward card.');
$heldRail = '';
$heldStart = strpos($railStyle, '.bp-reward-rail.is-dragging');
if ($heldStart !== false) {
    $heldEnd = strpos($railStyle, '}', $heldStart);
    $heldRail = substr($railStyle, $heldStart, $heldEnd === false ? 300 : $heldEnd - $heldStart);
}
editorCheck(strpos($heldRail, 'pointer-events') === false, 'A held rail never takes the pointer away from the reward it holds.');

// An icon the bundle does not carry never renders.
$icons = (string)file_get_contents($root . '/templates/default/css/vendor/fontawesome/css/all.min.css');
editorCheck(strpos($icons, '.fa-award') !== false, 'The bundled icon set carries the award icon.');
editorCheck(strpos($icons, '.fa-sparkles') === false, 'The bundled icon set carries no sparkles icon.');
$pageSource = (string)file_get_contents($root . '/templates/default/inc/battlepass.php');
editorCheck(strpos($pageSource, 'fa-solid fa-award') !== false, 'The progress card shows the award icon.');
editorCheck(strpos($pageSource, 'fa-sparkles') === false, 'The page uses no icon the bundle does not carry.');
editorCheck(strpos($interfaceSource, 'fa-sparkles') === false, 'The interface uses no icon the bundle does not carry.');

// ---------------------------------------------------------------------
// 14. The installer carries the universal draft console as a step of its own.
// ---------------------------------------------------------------------
$installerSource = (string)file_get_contents($root . '/install/install.php');
editorCheck(strpos($installerSource, "action === 'autodraft'") !== false, 'The installer accepts the universal draft actions.');
editorCheck(strpos($installerSource, "action === 'autodraft_continue'") !== false, 'The installer can continue past the universal draft step.');
editorCheck(strpos($installerSource, 'SetupAutodraft::render(') !== false, 'The installer renders the universal draft workspace.');
$stepLibrary = (string)file_get_contents($root . '/install/lib/SetupAutodraft.php');
editorCheck(strpos($stepLibrary, 'Game\AutoDraftRuntime') !== false, 'The installer step uses the same draft authority as the console.');
editorCheck(strpos($stepLibrary, 'autoConfigure(') !== false, 'The installer step runs Easy Setup / AutoConfigure.');
editorCheck(strpos($stepLibrary, 'CommerceMode::SAFE') !== false && strpos($stepLibrary, 'CommerceMode::UNSAFE') !== false, 'The installer step offers the commerce safety mode.');
editorCheck(strpos($stepLibrary, 'mapping_overrides') !== false, 'The installer step accepts the mapping corrections.');
editorCheck(strpos($stepLibrary, 'contract_json') !== false, 'The installer step offers the advanced contract editor and the legacy import.');
editorCheck(strpos($stepLibrary, '->stage(') !== false, 'The installer step stages the reviewed contract.');
editorCheck(strpos($stepLibrary, '->activate(') !== false, 'The installer step activates the reviewed contract.');
editorCheck(strpos($stepLibrary, '->deactivate(') !== false, 'The installer step keeps the explicit legacy rollback.');
editorCheck(strpos($stepLibrary, '->check(') !== false, 'The installer step checks the database.');
editorCheck(strpos($stepLibrary, 'autodraft_confirm') !== false, 'The installer step requires the reviewed confirmation.');
$steps = (string)file_get_contents($root . '/install/definitions.php');
editorCheck(strpos($steps, "'Universal draft'") !== false, 'The installer lists the universal draft as a step.');

echo 'PASS: ' . $checks . " OmniDragon Editor write path and AdminCP dispatch checks. Synthetic only; no database, HTTP or writes.\n";

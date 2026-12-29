<?php
declare(strict_types=1);

/**
 * Pure CLI controller/view fixture. No installed bootstrap, SQL, HTTP or file/log writes.
 * --preview pending|applied|incompatible|workshop prints self-contained HTML to stdout only.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Admin\Workspace;
use ZendaMod\CommerceCore\Config\Settings;

$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';
require $root . '/admincp/inc/configuration.php';
define('access', 'admincp');
define('__BASE_URL__', 'https://commerce-fixture.invalid/');

function config($name, $return = false) {
    if ($name !== 'admins') throw new LogicException('Unexpected fixture configuration access.');
    return ['FixtureOwner' => 100, 'FixtureStaff' => 50];
}
function backend() {
    ++$GLOBALS['commerceFixtureResolutions'];
    return new class {
        public function services() { return new class {
            public function get($name) {
                if ($name === 'commerce.core') return $GLOBALS['commerceFixtureCore'];
                if ($name === 'commerce.api') return commerceFixtureApi();
                throw new LogicException('Unexpected fixture service.');
            }
        }; }
    };
}
function omniversalSdk() {
    ++$GLOBALS['commerceFixtureResolutions'];
    return new class {
        public function itemCommerce() { return $GLOBALS['commerceFixtureCore']; }
    };
}
function admincp_base($module = ''): string { return __BASE_URL__ . 'admincp/?module=' . $module; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . str_repeat('a', 64) . '">'; }
function message($type, $text): void {
    $GLOBALS['commerceFixtureMessages'][] = [$type, $text];
    echo '<div role="alert" class="alert alert-' . admincfg_escape($type === 'error' ? 'danger' : $type) . '">' . $text . '</div>';
}

final class CommerceAdminFixtureCore
{
    public array $values;
    public array $calls = [];
    public bool $applied = false;
    public bool $compatible = true;
    public bool $hostile = false;
    public string $failure = '';

    public function __construct() {
        $this->values = Settings::defaults();
        $preset = Presets::defaults('kayito97k');
        foreach (array_keys($this->values) as $key) if (array_key_exists($key, $preset)) $this->values[$key] = $preset[$key];
        $this->values['currencies'] = ['ZEN' => ['database' => 'game', 'schema' => 'dbo', 'table' => 'warehouse', 'key' => 'AccountID', 'column' => 'Money', 'owner' => 'account', 'maximum' => 2000000000, 'active' => true]];
    }
    public function settings(): array { return $this->values; }
    public function adapter() {
        return new class {
            public function capabilities(): array {
                return ['max_item_level'=>11, 'supported_options'=>['skill','luck','excellent','additional','ancient']];
            }
        };
    }
    // A workspace that shows media resolves file locations against the install
    // root. The double answers with a scratch directory so the view can render
    // without reading the deployment or writing anything.
    public function root(): string { return rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/'); }
    public function saveSettings(array $values, string $actor, string $ip): void {
        $this->calls[] = ['save', $actor, $ip];
        $this->values = Settings::validate($values);
    }
    public function migrations() {
        return new class($this) {
            private CommerceAdminFixtureCore $core;
            public function __construct(CommerceAdminFixtureCore $core) { $this->core = $core; }
            public function status(): array {
                return array_map(function ($version): array { return ['version' => $version, 'status' => $this->core->applied ? 'APPLIED' : 'PENDING', 'checksum' => str_repeat('a', 64)]; }, ['001_core', '002_item_market']);
            }
            public function apply(string $actor, string $ip): array {
                $this->core->calls[] = ['migrate', $actor, $ip];
                $this->core->applied = true;
                return ['001_core', '002_item_market'];
            }
        };
    }
    public function validateCompatibility(array $settings = []): array {
        if ($this->failure === 'domain') throw new DomainException('Review <script>fixtureAttack()</script> before saving.');
        if ($this->failure === 'internal') throw new RuntimeException('PRIVATE-DRIVER-DETAIL fixture-only');
        $issue = $this->hostile ? '<img src=x onerror="fixtureAttack()">' : 'warehouse.Items must match the configured binary capacity.';
        $subsystems = [];
        foreach (['storage', 'economy', 'recipes'] as $name) $subsystems[$name] = ['enabled' => !empty($settings['subsystems'][$name]), 'compatible' => $this->compatible, 'errors' => $this->compatible ? [] : [$issue]];
        return ['ok' => $this->compatible, 'compatible' => $this->compatible, 'profile' => $settings['profile'] ?? 'kayito97k', 'subsystems' => $subsystems,
            'errors' => $this->compatible ? [] : [$issue], 'warnings' => [$this->hostile ? '<script>fixtureAttack()</script>' : 'Metadata compatibility does not verify the deployed item format.'], 'diagnostics' => $this->diagnosticReport($settings ?: $this->values),
            'groups' => [['label' => $this->hostile ? '<svg onload="fixtureAttack()">' : 'Warehouse', 'connection' => 'game', 'table' => 'dbo.warehouse', 'ok' => $this->compatible, 'errors' => $this->compatible ? [] : [$issue]]]];
    }
    public function autoDetect(): array {
        $this->calls[] = ['detect'];
        $next = $this->values;
        $next['serial']['column'] = 'DetectedSerial';
        $next['enabled'] = false;
        $next['format_verified'] = false;
        $next['subsystems'] = Settings::defaults()['subsystems'];
        return ['ok' => $this->compatible, 'profile' => 'kayito97k', 'profile_label' => 'Kayito 0.97k', 'item_bytes' => 10, 'codec' => 'kayito97k-10', 'currencies_count' => 1,
            'summary' => ['Detected 10-byte item metadata.', $this->hostile ? '<script>fixtureAttack()</script>' : 'Detected one currency mapping.'], 'settings' => $next, 'validation' => $this->validateCompatibility($next)];
    }
    public function autoConfigure(string $actor, string $ip, bool $applyMigrations): array {
        if ($this->failure === 'domain') throw new DomainException('Review <script>fixtureAttack()</script> before saving.');
        if ($this->failure === 'internal') throw new RuntimeException('PRIVATE-DRIVER-DETAIL fixture-only');
        if ($applyMigrations) $this->migrations()->apply($actor, $ip);
        $report = $this->autoDetect();
        $this->saveSettings($report['settings'], $actor, $ip);
        if ($applyMigrations) $report['migrated'] = ['001_core', '002_item_market'];
        return $report;
    }
    private function diagnosticReport(array $settings): array {
        $ok = $this->compatible && !empty($settings['format_verified']);
        return ['ok' => $ok, 'read_only' => !$ok || empty($settings['enabled']), 'checks' => [
            ['code' => 'warehouse.binary', 'ok' => $this->compatible, 'message' => $this->hostile ? '<img src=x onerror="fixtureAttack()">' : 'Native storage metadata matches the configured item width.'],
            ['code' => 'format.verified', 'ok' => !empty($settings['format_verified']), 'message' => 'The configured binary codec requires explicit deployment verification.'],
        ]];
    }
    public function diagnose(): array { return $this->diagnosticReport($this->values); }
    // The serial allocator review. The double reports an unreviewed allocator
    // so the panel can be checked without a database.
    public function serialContractReview(): array {
        $this->calls[] = ['serial-review'];
        $hash = str_repeat('a', 64);
        return [
            'ok' => false,
            'code' => 'serial.contract_unverified',
            'mismatch' => 'fingerprint',
            'message' => 'No reviewed concurrency-safe native serial allocator contract matches the current procedure.',
            'procedure' => 'dbo.WZ_GetItemSerial',
            'definition_hash' => $hash,
            'configured' => ['profile' => 'kayito97k', 'bits' => 32, 'result_column' => 'ItemSerial'],
            'reviewed' => [],
            'definition' => 'CREATE PROCEDURE dbo.WZ_GetItemSerial AS BEGIN SELECT 1; END',
            'candidate' => ['profile' => 'kayito97k', 'bits' => 32, 'result_column' => 'ItemSerial', 'candidate' => true, 'review_required' => true],
            'registry_snippet' => "    '".$hash."' => [",
        ];
    }
    // The real item catalog service, over a repository that holds nothing. The
    // AdminCP hands this service to the recipe templates, which ask it for an
    // active version, so a stand-in object would not satisfy them.
    public function catalog() { return new \ZendaMod\CommerceCore\Domain\Items\ItemCatalogService(new class {
        public function versions(): array { return []; }
        public function items(int $versionId, int $limit = 100): array { return []; }
        public function active(): ?array { return null; }
        public function item(int $group, int $index): ?array { return null; }
    }); }
    public function recipes() {
        return new class($this) {
            private $core;
            public function __construct($core) { $this->core = $core; }
            public function list(): array { return []; }
            public function get(int $id): ?array { return null; }
            public function save(array $recipe, string $actor, string $ip): array {
                if ($this->core->failure === 'recipe') throw new DomainException('The synthetic recipe failed validation.');
                $this->core->calls[] = ['save_recipe', $recipe['code'] ?? ''];
                return array_replace($recipe, ['id' => 123]);
            }
            public function delete(int $id, string $actor, string $ip): bool {
                $this->core->calls[] = ['delete_recipe', $id];
                return true;
            }
            public function deleteMany(array $ids, string $actor, string $ip): int {
                $this->core->calls[] = ['bulk_delete_recipes', count($ids)];
                return count($ids);
            }
        };
    }
    public function economy() { return new class {
        public function history(): array { return []; }
        public function queue(): array { return []; }
    }; }
    public function market() { return new class { public function browse(array $filters, int $page, int $limit): array { return ['items' => [], 'total' => 0]; } }; }
    // The Webshop services the AdminCP section renders through. They answer
    // from memory: no schema is created, no order is read and no package is
    // ever delivered by this fixture.
    public function webshop() { return new class {
        public function previewTooltip(array $request): array { return ['item' => [], 'html' => '', 'text' => '']; }
        public function orderHistory(?string $account = null, int $limit = 25): array { return []; }
    }; }
    public function webshopCatalog() { return new class($this) {
        private $core;
        public function __construct($core) { $this->core = $core; }
        public function ensureInitialized(): void {}
        public function availableCurrencies(): array { return ['ZEN' => 'Zen (ZEN)']; }
        public function defaultCurrencyCode(): string { return 'ZEN'; }
        public function categories(bool $onlyEnabled = true): array { return []; }
        public function stats(): array { return ['categories' => 0, 'items' => 0, 'packages' => 0, 'orders' => 0, 'revenue' => []]; }
        public function getItemById(int $itemId, bool $includeDisabled = false): ?array { return null; }
        public function searchItems(array $filters = [], int $page = 1, int $perPage = 24): array { return ['items' => [], 'total' => 0]; }
        public function deleteItem(int $id): bool { $this->core->calls[] = ['delete_item', $id]; return true; }
        public function deleteCategory(int $id): bool { $this->core->calls[] = ['delete_category', $id]; return true; }
        public function seedDefaults(?string $currencyCode = null): array {
            $this->core->calls[] = ['seed_defaults', $currencyCode];
            return ['categories' => 1, 'items' => 2, 'packages' => 3];
        }
    }; }
    public function itemPackages() { return new class($this) {
        private $core;
        public function __construct($core) { $this->core = $core; }
        public function listPackages(array $filters = [], bool $onlyEnabled = true): array { return []; }
        public function findPackageForAdmin(int $packageId): ?array { return null; }
        public function deletePackage(int $id): bool { $this->core->calls[] = ['delete_package', $id]; return true; }
    }; }
}

require_once __DIR__ . '/Support/CommerceCoreSyntheticApi.php';

/**
 * The Commerce Core gateway, built over synthetic collaborators.
 *
 * The AdminCP feature sections read through the gateway. This one answers
 * from memory: the global catalog is not installed, so the products section
 * renders its pre-migration state, and no optional feature is bound, so each
 * launcher reports that plainly instead of pretending the feature is live.
 */
function commerceFixtureApi(): \ZendaMod\CommerceCore\Api\CommerceCoreAPI
{
    static $api = null;
    if ($api !== null) {
        $GLOBALS['commerceFixtureGatewayConnection'] = $GLOBALS['commerceFixtureGatewayConnection'] ?? null;
        return $api;
    }
    $connection = new CommerceCoreSyntheticConnection();
    $GLOBALS['commerceFixtureGatewayConnection'] = $connection;
    return $api = commerceCoreSyntheticApi([], $connection);
}

/** The synthetic session the fixture's gateway reads through, once it exists. */
function commerceFixtureGatewayConnection(): ?CommerceCoreSyntheticConnection
{
    commerceFixtureApi();
    $connection = $GLOBALS['commerceFixtureGatewayConnection'] ?? null;
    return $connection instanceof CommerceCoreSyntheticConnection ? $connection : null;
}

function commerceFixtureRender(CommerceAdminFixtureCore $core, string $tab = 'setup', array $post = [], array $session = [], array $query = []): array {
    $GLOBALS['commerceFixtureCore'] = $core;
    $GLOBALS['commerceFixtureResolutions'] = 0;
    $GLOBALS['commerceFixtureMessages'] = [];
    $GLOBALS['admin_module_workspace_rendering'] = true;
    $_SESSION = array_replace(['valid' => true, 'userid' => 1, 'username' => 'FixtureOwner', 'admincp_verified_user' => 'FixtureOwner', 'admincp_verified_at' => time(), 'csrf_token' => str_repeat('a', 64)], $session);
    $_SERVER = ['REQUEST_METHOD' => $post ? 'POST' : 'GET', 'REMOTE_ADDR' => '192.0.2.10'];
    $commerceMember='commerceconfig';
    foreach(Workspace::FAMILY as $memberId=>$definition) if(in_array($tab,$definition['tabs'],true)){$commerceMember=$memberId;break;}
    $_GET = array_replace(['module' => 'modules_manager', 'config' => 'commerce_core', 'tab' => $tab, 'member' => $commerceMember], $query);
    $_POST = $post;
    $_FILES = [];
    http_response_code(200);
    ob_start();
    try {
        // The Commerce Core setup and diagnostics panels are retired. The
        // universal draft owns the setup and the database diagnostics tab owns
        // the evidence, so the commerce surface renders only its own sections.
        include dirname(__DIR__, 2) . '/admincp/modules/commerce_core.php'; $html = ob_get_contents();
    }
    finally { ob_end_clean(); }
    return ['html' => $html, 'messages' => $GLOBALS['commerceFixtureMessages'], 'resolved' => $GLOBALS['commerceFixtureResolutions'], 'status' => http_response_code()];
}
function commerceFixtureDom(string $html): DOMXPath {
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try { $doc->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>'); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    return new DOMXPath($doc);
}
function commerceFixturePost(string $action, array $extra = []): array {
    return array_replace(['commerce_action' => $action, 'csrf_token' => str_repeat('a', 64), 'commerce_complete' => '1'], $extra);
}
function commerceFixtureForm(DOMXPath $dom, string $action, ?string $submitter = null): array {
    $forms = $dom->query('//form[.//*[@name="commerce_action" and @value="' . $action . '"]]');
    if ($forms->length !== 1) throw new RuntimeException('Expected one rendered form for ' . $action . '.');
    $pairs = [];
    foreach ($dom->query('.//input[@name]|.//textarea[@name]|.//select[@name]', $forms->item(0)) as $field) {
        if ($field->hasAttribute('disabled')) continue;
        if (in_array($field->getAttribute('type'), ['checkbox', 'radio'], true) && !$field->hasAttribute('checked')) continue;
        if ($field->tagName === 'select') {
            $selected = $dom->query('.//option[@selected]', $field)->item(0) ?? $dom->query('.//option', $field)->item(0);
            $value = $selected ? $selected->getAttribute('value') : '';
        } else $value = $field->tagName === 'textarea' ? $field->textContent : $field->getAttribute('value');
        $pairs[] = urlencode($field->getAttribute('name')) . '=' . urlencode($value);
    }
    if ($submitter !== null) {
        $buttons = $dom->query('.//button[@type="submit" and @name="commerce_action" and @value="' . $submitter . '"]', $forms->item(0));
        if ($buttons->length !== 1) throw new RuntimeException('Expected one rendered submitter for ' . $submitter . '.');
        $pairs[] = 'commerce_action=' . urlencode($submitter);
    }
    parse_str(implode('&', $pairs), $post);
    return $post;
}

set_error_handler(static function ($level, $message, $file, $line): void { throw new ErrorException($message, 0, $level, $file, $line); });
$commerceFixtureSummary = ['checks' => 0, 'failure' => ''];
// The summary is printed when the process ends, so a request that ends the
// process itself - the read-only catalogue preview does - is still reported.
register_shutdown_function(static function () use (&$commerceFixtureSummary): void {
    $last = error_get_last();
    if ($commerceFixtureSummary['failure'] === '' && is_array($last)
        && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        $commerceFixtureSummary['failure'] = 'the fixture ended with ' . $last['message'];
    }
    if ($commerceFixtureSummary['failure'] !== '') {
        fwrite(STDERR, 'FAILED: ' . $commerceFixtureSummary['failure'] . PHP_EOL);
        return;
    }
    echo 'PASS: ' . $commerceFixtureSummary['checks'] . ' Commerce Core AdminCP controller/view checks. Synthetic services only; no installed bootstrap, SQL, HTTP or writes.' . PHP_EOL;
});
try {
    if (($argv[1] ?? '') === '--preview') {
        $scenario = $argv[2] ?? 'pending';
        if (!in_array($scenario, ['pending', 'applied', 'incompatible', 'workshop'], true)) throw new InvalidArgumentException('Preview must be pending, applied, incompatible or workshop.');
        $core = new CommerceAdminFixtureCore();
        $core->applied = $scenario !== 'pending';
        $core->compatible = $scenario !== 'incompatible';
        $view = commerceFixtureRender($core, $scenario === 'workshop' ? 'recipes' : 'setup', $scenario === 'incompatible' ? commerceFixturePost('auto_detect') : []);
        if ($scenario === 'workshop') {
            // Inert demonstration only; never saved or passed to a storage/economy service.
            $recipe = ['code' => 'fixture_workshop', 'name' => 'Synthetic Workshop Preview', 'base_success_rate' => 7500, 'max_success_rate' => 9000, 'failure_behavior' => 'KEEP', 'is_enabled' => false, 'restrictions' => ['workshop_type' => 'fusion'], 'components' => [
                ['role' => 'INGREDIENT', 'rules' => ['id' => 'base', 'group' => 0, 'min_index' => 0, 'max_index' => 10, 'quantity' => 1], 'weight' => 1],
                ['role' => 'INGREDIENT', 'rules' => ['id' => 'donor', 'group' => 0, 'min_index' => 0, 'max_index' => 10, 'quantity' => 1], 'weight' => 1],
                ['role' => 'CURRENCY', 'rules' => ['code' => 'ZEN', 'amount' => 100], 'weight' => 1],
                ['role' => 'REWARD', 'rules' => ['source' => 'base', 'quantity' => 1, 'pool' => 'result', 'increment' => ['level' => 1], 'add_options' => ['excellent' => 1], 'merge' => ['sources' => ['donor'], 'same_item' => true, 'fields' => ['level' => 'max', 'luck' => 'or', 'excellent' => 'or', 'ancient' => 'compatible', 'harmony' => 'compatible', 'sockets' => 'compatible']]], 'weight' => 1],
                ['role' => 'REWARD', 'rules' => ['currency' => ['code' => 'ZEN', 'amount' => 5], 'quantity' => 1, 'pool' => 'recycling'], 'weight' => 1],
            ]];
            $view['html'] = preg_replace_callback('/(<textarea\b[^>]*id="recipe_json_textarea"[^>]*>).*?(<\/textarea>)/s', static function (array $match) use ($recipe): string { return $match[1] . admincfg_escape(json_encode($recipe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . $match[2]; }, $view['html']);
        }
        $css = '';
        foreach (['style.min.css', 'components/shared.css', 'components/admin-inline.css', 'components/admin-configuration.css', 'components/admin-palette.css', 'components/admin-module-workspace.css', 'components/admin-server-mode.css', 'components/admin-commerce-core.css'] as $relative) {
            $path = $root . '/admincp/css/' . $relative;
            if (is_file($path)) $css .= file_get_contents($path) . "\n";
        }
        // Strip all resource references; CSP also prevents requests and form submission.
        $css = preg_replace('/@import\s+[^;]+;/i', '', $css);
        $css = preg_replace('/url\([^)]*\)/i', 'none', $css);
        $html = preg_replace('/<link\b[^>]*>/i', '', $view['html']);
        $html = preg_replace('/href="https:[^"]*"/i', 'href="#"', $html);
        $script = $scenario === 'workshop' ? '<script>' . str_ireplace('</script', '<\/script', file_get_contents($root . '/admincp/js/commerce-recipes.js')) . '</script>' : '';
        $scriptPolicy = $scenario === 'workshop' ? " script-src 'unsafe-inline';" : '';
        echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\';' . $scriptPolicy . ' form-action \'none\'; base-uri \'none\'"><title>Commerce Core synthetic preview</title><style>' . $css . '</style></head><body class="admincp-compact"><div id="main-wrapper"><main class="page-wrapper"><div class="container-fluid">' . $html . '</div></main></div>' . $script . '</body></html>';
        exit;
    }

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks, &$commerceFixtureSummary): void {
        if (!$condition) {
            $commerceFixtureSummary['failure'] = $label;
            throw new RuntimeException('FAIL: ' . $label);
        }
        ++$checks;
        $commerceFixtureSummary['checks'] = $checks;
    };
    $core = new CommerceAdminFixtureCore();
    $callsOfType = static function (array $calls, string $type): array {
        return array_values(array_filter($calls, static fn(array $call): bool => (string)($call[0] ?? '') === $type));
    };
    $writeCalls = static function (array $calls): array {
        return array_values(array_filter($calls, static fn(array $call): bool => in_array((string)($call[0] ?? ''), ['save', 'migrate', 'save_recipe', 'delete_recipe', 'bulk_delete_recipes', 'delete_item', 'delete_category', 'seed_defaults', 'delete_package'], true)));
    };
    // The Commerce Core setup and diagnostics panels are retired. The universal
    // draft owns the setup and the database diagnostics tab owns the evidence,
    // so the panels that duplicated them are gone.
    foreach (['setup.php', 'easy-setup.php', 'warnings.php', 'diagnostics.php'] as $panel) {
        $check(!is_file(dirname(__DIR__, 2) . '/admincp/modules/commerce_core/' . $panel), 'The retired Commerce Core panel is gone: ' . $panel);
    }
    // The member navigation belongs to a family member, so it is asserted on a
    // member screen.
    $memberScreen = commerceFixtureDom(commerceFixtureRender($core, 'recipes')['html']);
    $check($memberScreen->query('//nav[contains(@class,"commerce-tabs")]/a')->length === count(Workspace::memberTabs('workshop')) && $memberScreen->query('//nav[contains(@class,"commerce-tabs")]/a[@aria-current="page"]')->length === 1, 'A member shows exactly its own sections and one active tab.');
    $configScreen = commerceFixtureDom(commerceFixtureRender($core, 'profiles')['html']);
    $check($configScreen->query('//nav[contains(@class,"commerce-tabs")]/a')->length === count(Workspace::memberTabs('commerceconfig')), 'The configuration member shows exactly the sections it owns.');
    // The owner check and the CSRF guard still precede every service access.
    foreach ([['valid' => false], ['username' => 'FixtureStaff', 'admincp_verified_user' => 'FixtureStaff'], ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]] as $session) {
        $denied = commerceFixtureRender(new CommerceAdminFixtureCore(), 'profiles', [], $session);
        $check($denied['status'] === 403 && $denied['resolved'] === 0, 'Owner identity and current elevation are checked before resolving the facade.');
    }
    foreach ([['csrf_token' => 'wrong'], ['csrf_token' => ['invalid']], ['commerce_complete' => '0']] as $invalid) {
        $deniedCore = new CommerceAdminFixtureCore();
        $denied = commerceFixtureRender($deniedCore, 'profiles', commerceFixturePost('auto_configure', $invalid));
        $check($denied['status'] === 403 && $denied['resolved'] === 0 && !$deniedCore->calls, 'Invalid token or incomplete form is rejected before service access.');
    }
    // The review action still reaches the deployment, so its failures are
    // rendered and escaped by the real controller and view.
    $reviewForm = ['profile' => 'kayito97k', 'codec' => 'kayito97k-10', 'item_bytes' => '10',
        'disconnect_grace_seconds' => '60', 'enabled' => '0', 'format_verified' => '0', 'format_evidence' => '',
        'mappings' => '{}', 'serial' => '{}', 'offline_activity' => '[]', 'codec_layout' => '{}',
        'subsystems' => ['storage' => '0', 'economy' => '0', 'recipes' => '0']];
    $domainCore = new CommerceAdminFixtureCore(); $domainCore->failure = 'domain';
    $domain = commerceFixtureRender($domainCore, 'profiles', commerceFixturePost('validate_settings', $reviewForm));
    $check(strpos($domain['html'], '&lt;script&gt;fixtureAttack()&lt;/script&gt;') !== false && commerceFixtureDom($domain['html'])->query('//script[not(@src)]')->length === 0, 'Action validation messages are escaped by the real controller/view.');
    $internalCore = new CommerceAdminFixtureCore(); $internalCore->failure = 'internal';
    $internal = commerceFixtureRender($internalCore, 'profiles', commerceFixturePost('validate_settings', $reviewForm));
    $check(strpos($internal['html'], 'PRIVATE-DRIVER-DETAIL') === false && !empty($internal['messages']) && $internal['messages'][0][0] === 'error', 'Unexpected action failures render a safe error without private driver details.');
    foreach (array_keys(Workspace::TABS) as $tab) {
        $tabCore = new CommerceAdminFixtureCore();
        $view = commerceFixtureRender($tabCore, $tab);
        $check(!$view['messages'] && $writeCalls($tabCore->calls) === [] && !$tabCore->applied, 'Pre-migration ' . $tab . ' view remains read-only through synthetic services.');
    }
    $profileCore = new CommerceAdminFixtureCore();
    $profileView = commerceFixtureRender($profileCore, 'profiles');
    $profileDom = commerceFixtureDom($profileView['html']);
    $check($profileDom->query('//select[@id="profile-level"]/option')->length === 12
        && $profileDom->query('//select[@id="profile-level"]/option[@value="12"]')->length === 0,
        'Profiles render the synthetic adapter level cap rather than an assumed +15 capability.');
    $check(!$profileView['messages'] && $writeCalls($profileCore->calls) === [] && !$profileCore->applied,
        'Capability-backed profile rendering remains read-only.');

    // The products section is the one that reads through the Commerce Core
    // gateway. It must render the gateway's own answer, not a fallback that
    // hides a gateway that was never reached.
    $productsCore = new CommerceAdminFixtureCore();
    $gatewayConnection = commerceFixtureGatewayConnection();
    // Clear the recorded statements so the assertion proves this render used
    // the gateway, not an earlier one.
    if ($gatewayConnection !== null) $gatewayConnection->statements = [];
    $productsView = commerceFixtureRender($productsCore, 'products');
    $check($gatewayConnection instanceof CommerceCoreSyntheticConnection && $gatewayConnection->statements !== [],
        'The products section reads through the Commerce Core gateway the deployment handed it.');
    $check(strpos($productsView['html'], 'The global item catalog is not installed') !== false
        && strpos($productsView['html'], 'This commerce feature is temporarily unavailable') === false,
        'The products section renders the gateway answer instead of an unavailable notice.');
    $check(!$productsCore->calls && !$productsCore->applied, 'Reading the catalog through the gateway never writes.');

    $recipeCore = new CommerceAdminFixtureCore();
    $recipeView = commerceFixtureRender($recipeCore, 'recipes');
    $recipeDom = commerceFixtureDom($recipeView['html']);
    $check($recipeDom->query('//*[@id="commerce-recipe-builder"]')->length === 1, 'Recipe graphical builder container is rendered.');
    $check($recipeDom->query('//textarea[@id="recipe_json_textarea"]')->length === 1, 'Recipe JSON sync textarea is rendered.');
    $check($recipeDom->query('//*[@data-recipe-action="add-ingredient"]')->length === 1, 'Add ingredient graphical action is available.');
    $check($recipeDom->query('//*[@data-recipe-action="add-currency"]')->length === 1, 'Add currency graphical action is available.');
    $check($recipeDom->query('//*[@data-recipe-action="add-reward"]')->length === 1, 'Add reward graphical action is available.');
    $check($recipeDom->query('//script[not(@src)]|//*[@onclick or @onchange or @onsubmit]')->length === 0, 'Recipe GUI has no executable inline handlers.');
    $check($recipeDom->query('//section[contains(@class,"commerce-recipes-workspace")]//*[@id="commerce-recipes-table"]')->length === 1
        && $recipeDom->query('//section[contains(@class,"commerce-recipes-workspace")]//*[@id="commerce-recipe-builder"]')->length === 1,
        'Recipe list and editor share the scoped Commerce Core administrative workspace.');
    $iconActions = $recipeDom->query('//*[contains(concat(" ",normalize-space(@class)," ")," commerce-recipe-icon ")]');
    $check($iconActions->length >= 3, 'Recipe administration exposes compact icon actions.');
    foreach ($iconActions as $action) {
        $check(trim($action->textContent) === '' && $action->getAttribute('aria-label') !== '' && $action->getAttribute('title') !== ''
            && $action->getElementsByTagName('i')->length === 1, 'Admin icon actions retain accessible names and tooltips.');
    }
    $check($recipeDom->query('//*[@id="recipe-search-input" or @id="recipe-category-filter" or @id="recipe-status-filter"][@aria-label]')->length === 3,
        'Compact admin recipe filters have accessible names.');
    $draftDefinition = json_decode($recipeDom->query('//textarea[@id="recipe_json_textarea"]')->item(0)->textContent, true, 16, JSON_THROW_ON_ERROR);
    $check($draftDefinition['is_enabled'] === false && $draftDefinition['components'] === [] && $draftDefinition['code'] === '', 'New Workshop drafts are empty, disabled and contain no operational recipe.');
    $check($recipeDom->query('//select[@id="recipe-field-workshop-type"]/option')->length === 7, 'Workshop exposes six optional categories without configuring behavior.');

    $validRecipeJson = json_encode([
        'code' => 'test_wing_recipe',
        'name' => 'Test Wing Mix',
        'base_success_rate' => 6000,
        'max_success_rate' => 9000,
        'failure_behavior' => 'BURN',
        'is_enabled' => true,
        'components' => [
            ['role' => 'INGREDIENT', 'rules' => ['group' => 12, 'index' => 15, 'quantity' => 1, 'min_level' => 0, 'max_level' => 11]],
            ['role' => 'CURRENCY', 'rules' => ['code' => 'ZEN', 'amount' => 50000]],
            ['role' => 'REWARD', 'rules' => ['item' => ['group' => 12, 'index' => 0, 'level' => 0, 'durability' => 1, 'serial' => '0', 'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0], 'quantity' => 1, 'pool' => 'default']],
        ],
    ], JSON_THROW_ON_ERROR);

    $saveRecipePost = commerceFixturePost('save_recipe', ['recipe' => $validRecipeJson]);
    $savedRecipeResult = commerceFixtureRender($recipeCore, 'recipes', $saveRecipePost);
    $check($savedRecipeResult['messages'][0][0] === 'success' && count($recipeCore->calls) === 1 && $recipeCore->calls[0] === ['save_recipe', 'test_wing_recipe'], 'Saving recipe through AdminCP dispatches recipe repository save.');
    $savedRecipeDom = commerceFixtureDom($savedRecipeResult['html']);
    $savedDefinition = json_decode($savedRecipeDom->query('//textarea[@id="recipe_json_textarea"]')->item(0)->textContent, true, 16, JSON_THROW_ON_ERROR);
    $check($savedDefinition['id'] === 123 && $savedDefinition['code'] === 'test_wing_recipe', 'A successful save renders the returned persisted definition for continued editing.');

    $rejectedCore = new CommerceAdminFixtureCore();
    $rejectedCore->failure = 'recipe';
    $rejectedRecipe = json_decode($validRecipeJson, true, 16, JSON_THROW_ON_ERROR);
    $rejectedRecipe['name'] = 'Rejected </textarea><script>fixtureAttack()</script>';
    $rejectedRecipe['components'][2]['rules'] = ['source' => 'missing_ingredient', 'quantity' => 1, 'set' => ['luck' => true]];
    $rejectedRaw = json_encode($rejectedRecipe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $rejectedResult = commerceFixtureRender($rejectedCore, 'recipes', commerceFixturePost('save_recipe', ['recipe' => $rejectedRaw]));
    $rejectedDom = commerceFixtureDom($rejectedResult['html']);
    $check($rejectedResult['messages'][0][0] === 'error' && !$rejectedCore->calls, 'A rejected recipe save reports the validation error without a persistence call.');
    $check($rejectedDom->query('//textarea[@id="recipe_json_textarea"]')->item(0)->textContent === $rejectedRaw, 'Server validation rejection preserves the exact posted recipe definition.');
    $check($rejectedDom->query('//textarea[@id="recipe_json_textarea"]/parent::details[@open]')->length === 1 && $rejectedDom->query('//script[not(@src)]')->length === 0, 'The rejected raw definition is visible and escaped safely.');
    $malformedRaw = '{"name":"Still typing </textarea><script>fixtureAttack()</script>"';
    $malformedResult = commerceFixtureRender(new CommerceAdminFixtureCore(), 'recipes', commerceFixturePost('save_recipe', ['recipe' => $malformedRaw]));
    $malformedDom = commerceFixtureDom($malformedResult['html']);
    $check($malformedDom->query('//textarea[@id="recipe_json_textarea"]')->item(0)->textContent === $malformedRaw && $malformedDom->query('//script[not(@src)]')->length === 0, 'Malformed JSON also survives a rejected save without executable markup or an invented replacement.');

    // Currencies management and fast deletion verification
    $currencyCore = new CommerceAdminFixtureCore();
    $currencyCore->values['currencies']['WCOIN'] = ['database' => 'game', 'schema' => 'dbo', 'table' => 'CashShopData', 'key' => 'AccountID', 'column' => 'WCoinC', 'owner' => 'account', 'maximum' => 2000000000, 'active' => true];
    $currencyView = commerceFixtureRender($currencyCore, 'currencies');
    $currencyDom = commerceFixtureDom($currencyView['html']);
    $check($currencyDom->query('//form[@id="delete_form_WCOIN"]')->length === 1, 'Fast delete hidden form is rendered for custom currency WCOIN.');
    $check($currencyDom->query('//form[@id="delete_form_ZEN"]')->length === 0, 'No delete form is rendered for native ZEN currency.');
    $check($currencyDom->query('//button[@form="delete_form_WCOIN"]')->length >= 1, 'Fast delete action button is rendered for custom currency.');
    $check($currencyDom->query('//input[@name="currencies_form[ZEN][owner]"]')->length === 1, 'ZEN native currency explicitly includes owner mapping.');

    // Execute fast deletion
    $deletePost = commerceFixturePost('delete_currency', ['currency_code' => 'WCOIN']);
    $deleteResult = commerceFixtureRender($currencyCore, 'currencies', $deletePost);
    $check($deleteResult['messages'][0][0] === 'error' && isset($currencyCore->values['currencies']['WCOIN']),
        'An unconfirmed fast deletion is refused and the currency survives.');
    $deletePost = commerceFixturePost('delete_currency', ['currency_code' => 'WCOIN', 'confirm' => '1']);
    $deleteResult = commerceFixtureRender($currencyCore, 'currencies', $deletePost);
    $check($deleteResult['messages'][0][0] === 'success' && !isset($currencyCore->values['currencies']['WCOIN']), 'Fast deletion removes custom currency from Core settings.');

    // Attempting to delete native ZEN is rejected
    $deleteZenPost = commerceFixturePost('delete_currency', ['currency_code' => 'ZEN']);
    $deleteZenResult = commerceFixtureRender($currencyCore, 'currencies', $deleteZenPost);
    $check($deleteZenResult['messages'][0][0] === 'error' && isset($currencyCore->values['currencies']['ZEN']), 'Native ZEN currency cannot be deleted.');

    // -- The currency vocabulary is shared with the adapter --
    //
    // The AdminCP used to rewrite any database it did not recognise to the
    // game database, while the adapter read the same value as the account
    // database. A currency that named the account database was therefore
    // moved to the game one by saving the form.
    $vocabularyCore = new CommerceAdminFixtureCore();
    $vocabularyCore->values['account_database'] = 'Accounts';
    $vocabularyPost = commerceFixturePost('save_currencies', ['currencies_form' => [
        'ZEN' => ['code' => 'ZEN', 'database' => 'game', 'schema' => 'dbo', 'table' => 'warehouse', 'key' => 'AccountID', 'column' => 'Money', 'owner' => 'account', 'maximum' => '2000000000', 'active' => '1'],
        'WCOIN' => ['code' => 'WCOIN', 'database' => 'Me_MuOnline', 'schema' => 'dbo', 'table' => 'CashShopData', 'key' => 'AccountID', 'column' => 'WCoinC', 'owner' => 'account', 'maximum' => '2000000000', 'active' => '1'],
    ]]);
    $vocabularySave = commerceFixtureRender($vocabularyCore, 'currencies', $vocabularyPost);
    $check($vocabularySave['messages'][0][0] === 'success', 'A currency mapping is saved.');
    $check(($vocabularyCore->values['currencies']['WCOIN']['database'] ?? '') === 'account',
        'A currency that names the account database stays in the account database, and is not moved to the game one.');
    $adaptedVocabulary = \ZendaMod\CommerceCore\Adapters\MappingValidator::validate($vocabularyCore->values);
    $check(($adaptedVocabulary['currencies']['WCOIN']['database'] ?? '') === 'account',
        'The adapter reads the same currency in the same database, so the two no longer disagree.');

    // A name the AdminCP cannot resolve is kept as the operator wrote it.
    // The AdminCP does not know which physical database name the CMS
    // configuration will put in force, and guessing one is what moved a
    // balance to the wrong database before.
    $unknownCore = new CommerceAdminFixtureCore();
    $unknownCore->values['account_database'] = 'Accounts';
    $unknownPost = commerceFixturePost('save_currencies', ['currencies_form' => [
        'WCOIN' => ['code' => 'WCOIN', 'database' => 'NoSuchDatabase', 'schema' => 'dbo', 'table' => 'CashShopData', 'key' => 'AccountID', 'column' => 'WCoinC', 'owner' => 'account', 'maximum' => '2000000000', 'active' => '1'],
    ]]);
    $unknownSave = commerceFixtureRender($unknownCore, 'currencies', $unknownPost);
    $check($unknownSave['messages'][0][0] === 'success', 'A currency naming an unresolved database is still saved, for the operator to see.');
    $check(($unknownCore->values['currencies']['WCOIN']['database'] ?? '') === 'NoSuchDatabase',
        'A currency naming an unresolved database is kept as the operator wrote it, and is not quietly moved to the game database.');
    $unknownRejected = false;
    try {
        \ZendaMod\CommerceCore\Adapters\MappingValidator::validate($unknownCore->values);
    } catch (\DomainException $error) {
        $unknownRejected = true;
    }
    $check($unknownRejected,
        'The adapter refuses the unresolved database, so the deployment cannot run with it.');

    // An unknown owner is refused rather than quietly becoming the account owner.
    $ownerCore = new CommerceAdminFixtureCore();
    $ownerPost = commerceFixturePost('save_currencies', ['currencies_form' => [
        'WCOIN' => ['code' => 'WCOIN', 'database' => 'game', 'schema' => 'dbo', 'table' => 'CashShopData', 'key' => 'AccountID', 'column' => 'WCoinC', 'owner' => 'char', 'maximum' => '2000000000', 'active' => '1'],
    ]]);
    $ownerSave = commerceFixtureRender($ownerCore, 'currencies', $ownerPost);
    $check($ownerSave['messages'][0][0] === 'error', 'A currency with an unknown owner is refused instead of being saved.');
    $check(strpos((string)($ownerSave['messages'][0][1] ?? ''), 'owner') !== false,
        'The refusal names the vocabulary that was refused.');
    $check(!isset($ownerCore->values['currencies']['WCOIN']),
        'A refused currency is not written to the configuration.');

    // -- An irreversible action asks for a confirmation, on the server --
    //
    // The delete screens used to ask for confirmation in the browser only: a
    // modal, a JavaScript dialog, or nothing at all. A request that carried
    // a valid token and no confirmation deleted the thing anyway.
    $deleteCore = new CommerceAdminFixtureCore();
    $deleteCalls = count($deleteCore->calls);
    $unconfirmedRecipe = commerceFixtureRender($deleteCore, 'recipes', commerceFixturePost('delete_recipe', ['recipe_id' => '7']));
    $check($unconfirmedRecipe['messages'][0][0] === 'error' && count($deleteCore->calls) === $deleteCalls,
        'An unconfirmed recipe deletion is refused before the recipe service is reached.');
    $confirmedRecipe = commerceFixtureRender($deleteCore, 'recipes', commerceFixturePost('delete_recipe', ['recipe_id' => '7', 'confirm' => '1']));
    $check($confirmedRecipe['messages'][0][0] === 'success' && count($deleteCore->calls) === $deleteCalls + 1,
        'A confirmed recipe deletion reaches the recipe service.');
    $webshopPost = static fn(array $extra): array => array_replace(['webshop_action' => 'delete_item', 'item_id' => '3', 'csrf_token' => str_repeat('a', 64), 'commerce_complete' => '1'], $extra);
    $unconfirmedItem = commerceFixtureRender($deleteCore, 'webshop', $webshopPost([]));
    $check($unconfirmedItem['messages'][0][0] === 'error' && count($deleteCore->calls) === $deleteCalls + 1,
        'An unconfirmed Webshop item deletion is refused before the catalog is reached.');
    $confirmedItem = commerceFixtureRender($deleteCore, 'webshop', $webshopPost(['confirm' => '1']));
    $check($confirmedItem['messages'][0][0] === 'success' && count($deleteCore->calls) === $deleteCalls + 2,
        'A confirmed Webshop item deletion reaches the catalog.');
    $unconfirmedBulk = commerceFixtureRender($deleteCore, 'recipes', commerceFixturePost('bulk_delete_recipes', ['recipe_ids' => '[1,2]']));
    $check($unconfirmedBulk['messages'][0][0] === 'error' && count($deleteCore->calls) === $deleteCalls + 2,
        'An unconfirmed bulk recipe deletion is refused before the recipe service is reached.');

    // The forms carry the confirmation the server now requires.
    $deleteDom = commerceFixtureDom($deleteCore->calls ? commerceFixtureRender($deleteCore, 'recipes')['html'] : '');
    $check($deleteDom->query('//form[.//*[@name="commerce_action" and @value="delete_recipe"]]//input[@name="confirm"]')->length === 1,
        'The recipe deletion form carries the confirmation the server requires.');
    $check($deleteDom->query('//form[.//*[@name="commerce_action" and @value="bulk_delete_recipes"]]//input[@name="confirm"]')->length === 1,
        'The bulk recipe deletion form carries the confirmation the server requires.');
    $currencyDom = commerceFixtureDom(commerceFixtureRender($deleteCore, 'currencies')['html']);
    $check($currencyDom->query('//form[starts-with(@id,"delete_form_")]//input[@name="confirm"]')->length === 0,
        'A currency with no mapping renders no fast deletion form, so there is nothing to confirm.');

    // -- The Webshop panel never seeds a catalogue of its own --
    //
    // The catalogue is the global one, so the panel used to seed through the
    // schema helper with no schema of its own, and a deployment whose schema
    // is not dbo grew a second catalogue in dbo. The panel now refuses the
    // action and points the operator at the catalogue that owns the
    // definitions, and it never asks the service to seed.
    $seedCore = new CommerceAdminFixtureCore();
    $seedCalls = count($seedCore->calls);
    $seedPost = ['webshop_action' => 'seed_defaults', 'seed_currency' => 'WCOIN', 'csrf_token' => str_repeat('a', 64), 'commerce_complete' => '1'];
    $seeded = commerceFixtureRender($seedCore, 'webshop', $seedPost);
    $check(count($seedCore->calls) === $seedCalls,
        'The Webshop panel never asks the catalogue service to seed a catalogue of its own.');
    $check(($seeded['messages'][0][0] ?? '') === 'error'
        && strpos((string)($seeded['messages'][0][1] ?? ''), 'Manage product and package definitions in the global Commerce Core catalog.') !== false,
        'The Webshop panel refuses to seed and points the operator at the catalogue that owns the definitions.');


    // -- The catalogue editor renders the catalogue it was given --
    //
    // The products and packages sections read through the Commerce Core
    // gateway. With a catalogue installed they must show the products, the
    // packages and the editor - not a placeholder and not an empty table.
    $catalogueConnection = commerceFixtureGatewayConnection();
    $catalogueConnection->catalogInstalled = true;
    $catalogueConnection->seedCatalog(
        [
            [
                'id' => 1, 'sku' => 'ADMIN-BLADE', 'title' => 'Admin blade', 'description' => 'A seeded product.',
                'item_group' => 0, 'item_index' => 15, 'item_level' => 8, 'item_additional' => 0,
                'item_skill' => 1, 'item_luck' => 0, 'item_excellent' => 0, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 1, 'allow_luck' => 0, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 0, 'is_enabled' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
        ],
        [
            [
                'id' => 10, 'code' => 'ADMIN-PACK', 'name' => 'Admin pack', 'description' => 'A seeded package.',
                'is_enabled' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
        ],
        [
            [
                'id' => 20, 'package_id' => 10, 'product_id' => 1, 'item_group' => 0, 'item_index' => 0,
                'item_level' => 0, 'item_additional' => 0, 'item_skill' => 0, 'item_luck' => 0,
                'item_excellent' => 0, 'item_ancient' => 0, 'item_harmony' => 0, 'item_option380' => 0,
                'item_sockets' => '', 'item_durability' => null, 'quantity' => 2, 'sort_order' => 0,
            ],
            [
                'id' => 21, 'package_id' => 10, 'product_id' => null, 'item_group' => 0, 'item_index' => 1,
                'item_level' => 3, 'item_additional' => 0, 'item_skill' => 0, 'item_luck' => 0,
                'item_excellent' => 0, 'item_ancient' => 0, 'item_harmony' => 0, 'item_option380' => 0,
                'item_sockets' => '', 'item_durability' => null, 'quantity' => 3, 'sort_order' => 1,
            ],
        ],
        []
    );

    $catalogueCore = new CommerceAdminFixtureCore();
    $catalogueView = commerceFixtureRender($catalogueCore, 'products');
    $catalogueDom = commerceFixtureDom($catalogueView['html']);
    $check($catalogueDom->query('//form[@id="commerce-catalog-product-form"]')->length === 1,
        'The products section offers one product editor.');
    foreach ([
        'sku', 'title', 'description', 'item_group', 'item_index', 'item_level', 'item_additional',
        'item_skill', 'item_luck', 'item_excellent', 'item_ancient', 'item_harmony', 'item_option380',
        'item_sockets', 'item_durability', 'class_mask', 'min_level', 'max_level', 'is_stackable',
        'image_key', 'allow_skill', 'allow_luck', 'allow_ancient', 'allow_harmony', 'allow_option380',
        'max_sockets', 'is_enabled', 'min_exc_options', 'max_exc_options',
    ] as $catalogueField) {
        $check($catalogueDom->query('//form[@id="commerce-catalog-product-form"]//*[@name="' . $catalogueField . '"]')->length === 1,
            'The product editor exposes ' . $catalogueField . '.');
    }
    $check(strpos($catalogueView['html'], 'ADMIN-BLADE') !== false && strpos($catalogueView['html'], 'Admin blade') !== false,
        'The product list shows the products the catalogue holds.');
    $check($catalogueDom->query('//form[.//*[@name="catalog_action" and @value="product_status"]]//input[@name="csrf_token"]')->length === 1,
        'The product status action carries the security token.');
    $check($catalogueDom->query('//form[.//*[@name="catalog_action" and @value="product_status"]]//input[@name="enabled"]')->length === 1,
        'The product status action carries an explicit enabled value.');
    $check($catalogueDom->query('//input[@id="catalog-product-search"]')->length === 1,
        'The products list offers a search.');
    $check($catalogueDom->query('//select[@id="catalog-product-status"]')->length === 1,
        'The products list offers a status filter.');
    $check($catalogueDom->query('//*[@id="commerce-catalog-product-preview"]')->length === 1,
        'The product editor offers a live preview.');
    $check($catalogueDom->query('//script[not(@src)]|//*[@onclick or @onchange or @onsubmit]')->length === 0,
        'The catalogue editor has no executable inline handlers.');
    $check(preg_match_all('/<div\b/i', $catalogueView['html']) === preg_match_all('/<\/div>/i', $catalogueView['html']),
        'The catalogue editor keeps its div nesting balanced.');
    $catalogueEditView = commerceFixtureRender($catalogueCore, 'products', [], [], ['edit' => '1']);
    $catalogueTitle = $catalogueDom->query('//form[@id="commerce-catalog-product-form"]//input[@name="title"]')->item(0);
    $check($catalogueTitle !== null && !$catalogueTitle->hasAttribute('required')
        && strpos($catalogueView['html'], 'Title (optional)') !== false
        && strpos($catalogueView['html'], 'active Item.txt/XML catalog') !== false,
        'The new product editor explains the optional title and imported item-name default.');
    $catalogueEditDom = commerceFixtureDom($catalogueEditView['html']);
    $catalogueEditTitle = $catalogueEditDom->query('//form[@id="commerce-catalog-product-form"]//input[@name="title"]')->item(0);
    $check($catalogueEditTitle !== null && $catalogueEditTitle->getAttribute('value') === 'Admin blade',
        'The product editor opens the product it was asked for.');
    $catalogueAncientValues = [];
    foreach ($catalogueDom->query('//form[@id="commerce-catalog-product-form"]//select[@name="item_ancient"]/option/@value') as $catalogueAncientOption) {
        $catalogueAncientValues[] = $catalogueAncientOption->value;
    }
    $check($catalogueAncientValues === ['0', '5', '6'],
        'The product editor offers the three ancient options the platform knows.');
    $check(strpos($catalogueView['html'], 'Type 5 (Tier I)') !== false
        && strpos($catalogueView['html'], 'Type 6 (Tier II)') !== false,
        'The product editor names both ancient types.');
    $catalogueMaxLevel = $catalogueDom->query('//form[@id="commerce-catalog-product-form"]//input[@name="max_level"]')->item(0);
    $check($catalogueMaxLevel !== null && $catalogueMaxLevel->getAttribute('max') === '15',
        'The level constraint is capped at the highest item level the item format carries.');
    $check(stripos($catalogueView['html'], 'character level') === false,
        'The product editor does not call the item level a character level.');
    $catalogueExcBoxes = $catalogueDom->query('//form[@id="commerce-catalog-product-form"]//input[@name="allowed_exc_bits[]"]');
    $catalogueExcValues = [];
    foreach ($catalogueExcBoxes as $catalogueExcBox) {
        $catalogueExcValues[] = $catalogueExcBox->getAttribute('value');
    }
    $check($catalogueExcValues === ['0', '1', '2', '4', '8', '16', '32'],
        'The product editor offers the excellent options the item format carries, and keeps the empty answer.');

    $packageView = commerceFixtureRender($catalogueCore, 'products', [], [], ['products_tab' => 'packages', 'edit' => '10']);
    $packageDom = commerceFixtureDom($packageView['html']);
    $check($packageDom->query('//form[@id="commerce-catalog-package-form"]')->length === 1,
        'The packages section offers one package editor.');
    $check($packageDom->query('//fieldset[@data-catalog-member]')->length === 5,
        'The package editor shows the saved members and the rows an operator can add to.');
    $check($packageDom->query('//*[@name="members[0][source]"]')->length === 1,
        'A member carries an explicit source.');
    $check($packageDom->query('//*[@name="members[0][product_id]"]')->length === 1,
        'A member can point at a product.');
    $check($packageDom->query('//*[@name="members[0][quantity]"]')->length === 1,
        'A member carries a quantity.');
    $memberAncientValues = [];
    foreach ($packageDom->query('//select[@name="members[0][ancient]"]/option/@value') as $memberAncientOption) {
        $memberAncientValues[] = $memberAncientOption->value;
    }
    $check($memberAncientValues === ['0', '5', '6'],
        'A package member offers the same ancient options the product offers.');
    $check($packageDom->query('//*[@name="members[__new0__][include]"]')->length === 2,
        'A row the operator did not include is not a member.');
    $check($packageDom->query('//button[@name="member_action"]')->length === 6,
        'Every saved member can be moved up, moved down or removed.');
    $check(strpos($packageView['html'], '2 members') !== false,
        'The package list says how many members a package holds.');
    $check(strpos($packageView['html'], '5 items') !== false,
        'The package list says how many items a package delivers.');
    $check(preg_match_all('/<div\b/i', $packageView['html']) === preg_match_all('/<\/div>/i', $packageView['html']),
        'The package editor keeps its div nesting balanced.');

    // -- The package form says how many member rows it carries -------------
    //
    // PHP stops reading a request body at its input limit and drops the rest
    // without a word. The form therefore declares the rows it carries, and
    // the estimates the refusal relies on have to match the form that is
    // really rendered.
    $catalogPayload = \ZendaMod\CommerceCore\Domain\Catalog\PackageMemberPayload::class;
    $packageRows = $packageDom->query('//form[@id="commerce-catalog-package-form"]//fieldset[@data-catalog-member]');
    $packageCount = $packageDom->query('//form[@id="commerce-catalog-package-form"]//input[@name="member_count"]');
    $check($packageCount->length === 1,
        'The package form declares how many member rows it carries.');
    $check($packageCount->length === 1
        && (int)$packageCount->item(0)->getAttribute('value') === $packageRows->length,
        'The count the package form declares is the number of rows it renders.');
    $worstMemberRow = 0;
    foreach ($packageRows as $packageRow) {
        $rowFields = $packageDom->query('.//input | .//select | .//textarea', $packageRow);
        $worstMemberRow = max($worstMemberRow, $rowFields->length);
    }
    $check($worstMemberRow <= $catalogPayload::FIELDS_PER_MEMBER,
        'A member row never posts more variables than the payload estimate allows.');
    $packageOtherFields = $packageDom->query(
        '//form[@id="commerce-catalog-package-form"]//input[not(starts-with(@name,"members["))]'
        . ' | //form[@id="commerce-catalog-package-form"]//select[not(starts-with(@name,"members["))]'
        . ' | //form[@id="commerce-catalog-package-form"]//textarea[not(starts-with(@name,"members["))]'
    );
    $check($packageOtherFields->length + 1 <= $catalogPayload::FORM_FIELDS,
        'The variables the package form spends on anything but a member stay inside the estimate.');
    $check(strpos($packageView['html'], 'max_input_vars') !== false,
        'The package editor says which server setting decides how much of a form arrives.');

    $listingView = commerceFixtureRender($catalogueCore, 'products', [], [], ['products_tab' => 'listings']);
    $listingDom = commerceFixtureDom($listingView['html']);
    $check($listingDom->query('//form[.//*[@name="catalog_action" and @value="save_listing"]]//input[@name="csrf_token"]')->length === 1,
        'The listing form carries the security token.');
    $check($listingDom->query('//*[@name="currency_code"]')->length === 1,
        'The listing form offers the currency registry.');

    // A refused save must not clear the form.
    $refused = commerceFixtureRender($catalogueCore, 'products', [
        'catalog_action' => 'save_product', 'csrf_token' => str_repeat('a', 64), 'commerce_complete' => '1',
        'sku' => '', 'title' => 'Kept title', 'item_group' => '0', 'item_index' => '0',
    ]);
    $refusedDom = commerceFixtureDom($refused['html']);
    $refusedTitle = $refusedDom->query('//form[@id="commerce-catalog-product-form"]//input[@name="title"]')->item(0);
    $check($refusedTitle !== null && $refusedTitle->getAttribute('value') === 'Kept title',
        'A refused save hands the operator back what they typed.');
    $check(!empty($refused['messages']) && $refused['messages'][0][0] === 'error',
        'A refused save says what was wrong.');

    $hostile = commerceFixtureRender($catalogueCore, 'products', [
        'catalog_action' => 'save_product', 'csrf_token' => str_repeat('a', 64), 'commerce_complete' => '1',
        'sku' => '', 'title' => '</textarea><script>fixtureAttack()</script>',
    ]);
    $hostileDom = commerceFixtureDom($hostile['html']);
    $check($hostileDom->query('//script[not(@src)]')->length === 0, 'A hostile title stays escaped text.');

    // The preview answers the editor without writing anything.
    $previewStatements = count($catalogueConnection->statements);
    $catalogWorkspace = new \ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace($catalogueCore, static function () {
        return backend()->services()->get('commerce.api');
    });
    $catalogPreviewInput = [
        'kind' => 'product', 'sku' => 'LIVE-1', 'title' => 'Live draft',
        'item_group' => '0', 'item_index' => '15', 'item_level' => '3', 'item_skill' => '1',
    ];
    $previewPayload = json_decode(
        (string)require dirname(__DIR__, 2) . '/admincp/modules/commerce_core/catalog-preview.php',
        true
    );
    $check(is_array($previewPayload) && ($previewPayload['ok'] ?? false) === true,
        'The catalogue preview answers.');
    $check((string)($previewPayload['preview']['kind'] ?? '') === 'product',
        'The preview answers for the draft it was given.');
    $check(in_array('Level +3', (array)($previewPayload['preview']['options'] ?? []), true),
        'The preview lists the options the draft carries.');
    $previewWrites = array_filter(
        array_slice($catalogueConnection->statements, $previewStatements),
        static function (string $statement): bool {
            return (bool)preg_match('/^\s*(UPDATE|INSERT|DELETE)\b/i', $statement);
        }
    );
    $check($previewWrites === [], 'The preview writes nothing, allocates no serial and delivers nothing.');

    $commerceFixtureSummary['checks'] = $checks;
} finally {
    restore_error_handler();
}

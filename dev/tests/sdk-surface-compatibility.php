<?php
declare(strict_types=1);
/**
 * Omniversal SDK surface compatibility harness.
 *
 * One command that proves the four player and administration surfaces -
 * Webshop, Player Item Market, Workshop and the OmniDragon (Zenda) Editor
 * warehouse & inventory - execute through the Omniversal SDK and resolve no
 * legacy Commerce Core class.
 *
 *   C:\xampp\php\php.exe dev\tests\sdk-surface-compatibility.php
 *
 * The process refuses every `ZendaMod\CommerceCore\` autoload request, so a
 * legacy dependency is a failure here instead of a silent fallback. Nothing
 * in this harness opens a database, a network socket or an installed setting:
 * every service is synthetic and in memory.
 *
 * Layers of proof, in order:
 *
 *   1. Inventory      - every surface file exists and names no legacy class.
 *   2. Dependency     - every class a surface references resolves to the
 *                       canonical SDK tree or to a PHP built-in.
 *   3. Authority      - the real SDK runtime composes the three player
 *                       applications and one shared API, and the real player
 *                       storage gateway answers all four containers.
 *   4. Wiring         - the real page modules run against the real SDK
 *                       container and never touch a legacy class.
 *   5. Presentation   - the real templates render against SDK-owned classes.
 *   6. Independence   - no legacy file is loaded and no legacy class is asked
 *                       for by the time the harness finishes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/Support/DraftAuthority.php';

$root = dirname(__DIR__, 2);

// ---------------------------------------------------------------------------
// 1. Legacy-refusing runtime.
// ---------------------------------------------------------------------------
// The harness never loads includes/backend/autoload.php: that file resolves the
// legacy package on purpose, and this harness exists to prove the legacy
// package is not needed.
$legacyRequests = [];
spl_autoload_register(static function (string $class) use ($root, &$legacyRequests): void {
    if (strpos($class, 'ZendaMod\\CommerceCore\\') === 0) {
        $legacyRequests[] = $class;
        throw new LogicException('Legacy execution dependency refused: ' . $class);
    }
    $prefix = 'WebEngine\\Backend\\';
    if (strpos($class, $prefix) !== 0) return;
    $relative = substr($class, strlen($prefix));
    if (!preg_match('/^[A-Za-z0-9_\\\\]+$/D', $relative)) return;
    $path = $root . '/includes/backend/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) require_once $path;
});

$checks = 0;
$failures = [];
$declaredLegacySites = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    if (!$ok) { $failures[] = $label; return; }
    ++$checks;
};
$phase = static function (string $name, callable $body) use (&$failures): void {
    try {
        $body();
    } catch (\Throwable $error) {
        $failures[] = $name . ' :: ' . get_class($error) . ': ' . $error->getMessage()
            . ' @ ' . $error->getFile() . ':' . $error->getLine();
    }
};

// ---------------------------------------------------------------------------
// 2. The surfaces under proof.
// ---------------------------------------------------------------------------
$surfaces = [
    'webshop' => [
        'label' => 'Webshop',
        'files' => [
            'modules/usercp/webshop.php',
            'templates/default/inc/webshop.php',
        ],
    ],
    'item_market' => [
        'label' => 'Player Item Market',
        'files' => [
            'modules/usercp/itemmarket.php',
            'templates/default/inc/item-market.php',
        ],
    ],
    'workshop' => [
        'label' => 'Workshop',
        'files' => [
            'modules/usercp/workshop.php',
            'templates/default/inc/workshop.php',
            'templates/default/inc/workshop/item-card.php',
            'templates/default/inc/workshop/workbench.php',
        ],
    ],
    'editor_storage' => [
        'label' => 'OmniDragon (Zenda) Editor warehouse & inventory',
        'files' => [
            'modules/usercp/warehouse.php',
            'includes/backend/src/Modules/StorageModule.php',
            'includes/backend/src/Omniversal/PlayerStorage.php',
            'includes/backend/src/Omniversal/PlayerStorageInterface.php',
        ],
    ],
];

// ---------------------------------------------------------------------------
// 3. Inventory: the surfaces exist and name no legacy class.
// ---------------------------------------------------------------------------
$phase('inventory', static function () use ($surfaces, $root, $check): void {
    foreach ($surfaces as $id => $surface) {
        foreach ($surface['files'] as $relative) {
            $path = $root . '/' . $relative;
            $check(is_file($path), 'surface file exists: ' . $relative);
            if (!is_file($path)) continue;
            $source = (string)file_get_contents($path);
            $legacy = preg_match_all('/ZendaMod\\\\+CommerceCore\\\\/', $source);
            $check($legacy === 0, 'no legacy Commerce Core reference in ' . $relative . ' (' . $legacy . ' found)');
        }
        $check(count($surface['files']) > 0, 'surface has files: ' . $id);
    }
});

// ---------------------------------------------------------------------------
// 4. Dependency closure: every class a surface names is SDK canonical.
// ---------------------------------------------------------------------------
$symbolsOf = static function (string $file): array {
    $source = (string)file_get_contents($file);
    $tokens = token_get_all($source);
    $total = count($tokens);

    // The declared namespace and the import table decide how a short name in
    // the code resolves, so both are read before any symbol is judged.
    $namespace = '';
    $imports = [];
    for ($i = 0; $i < $total; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) continue;
        if ($token[0] === T_NAMESPACE) {
            for ($j = $i + 1; $j < $total; $j++) {
                if (!is_array($tokens[$j])) continue;
                if ($tokens[$j][0] === T_WHITESPACE) continue;
                if ($tokens[$j][0] === T_NAME_QUALIFIED || $tokens[$j][0] === T_STRING) {
                    $namespace = trim((string)$tokens[$j][1], '\\');
                }
                break;
            }
        }
        if ($token[0] === T_USE) {
            $isFunctionOrConst = false;
            for ($j = $i + 1; $j < $total; $j++) {
                if (!is_array($tokens[$j])) break;
                if ($tokens[$j][0] === T_WHITESPACE) continue;
                if ($tokens[$j][0] === T_FUNCTION || $tokens[$j][0] === T_CONST) { $isFunctionOrConst = true; }
                if ($tokens[$j][0] === T_NAME_QUALIFIED || $tokens[$j][0] === T_STRING) {
                    $target = trim((string)$tokens[$j][1], '\\');
                    if (!$isFunctionOrConst) {
                        $position = strrpos($target, '\\');
                        $short = $position === false ? $target : substr($target, $position + 1);
                        $imports[$short] = $target;
                    }
                }
                break;
            }
        }
    }

    $found = [];
    $skipNextName = false;
    $resolveShort = static function (string $text) use ($imports, $namespace): array {
        if (isset($imports[$text])) return [$imports[$text], $text];
        if ($namespace !== '' && preg_match('/^[A-Z]/', $text)) return [$namespace . '\\' . $text, $text];
        return [$text, $text];
    };
    for ($i = 0; $i < $total; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) continue;
        $id = $token[0];
        $text = $token[1];

        // A namespace declaration and an import statement are not class uses.
        if ($id === T_NAMESPACE || $id === T_USE) { $skipNextName = true; continue; }
        if ($skipNextName) {
            if ($id === T_WHITESPACE) continue;
            $skipNextName = false;
            continue;
        }
        if ($id === T_FUNCTION || $id === T_CONST) { $skipNextName = true; continue; }

        if ($id === T_NAME_QUALIFIED) { $found[$text] = $text; continue; }
        if ($id === T_NAME_FULLY_QUALIFIED) { $found[ltrim($text, '\\')] = ltrim($text, '\\'); continue; }
        if ($id !== T_STRING) continue;

        $next = $i + 1;
        while ($next < $total && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) $next++;
        $previous = $i - 1;
        while ($previous >= 0 && is_array($tokens[$previous]) && $tokens[$previous][0] === T_WHITESPACE) $previous--;

        $afterIsScope = $next < $total && $tokens[$next] === '::';
        $afterIsCall = $next < $total && $tokens[$next] === '(';
        $afterIsNew = $previous >= 0 && is_array($tokens[$previous]) && $tokens[$previous][0] === T_NEW;
        $afterIsMember = $previous >= 0 && is_array($tokens[$previous])
            && in_array($tokens[$previous][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
        $afterIsDeclaration = $previous >= 0 && is_array($tokens[$previous])
            && in_array($tokens[$previous][0], [T_FUNCTION, T_CONST], true);

        if ($afterIsMember || $afterIsDeclaration || $afterIsCall) continue;
        if ($afterIsScope || $afterIsNew) {
            [$qualified, $short] = $resolveShort($text);
            $found[$qualified] = $short;
            continue;
        }
        // A short type name that the file imported is a class dependency.
        if (isset($imports[$text])) { $found[$imports[$text]] = $text; continue; }
        // A capitalised short name with no import may be a class of the file's
        // own namespace, or a global class the namespace does not shadow.
        if (preg_match('/^[A-Z]/', $text)) {
            // A global constant such as ENT_QUOTES is not a class dependency.
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $text) && defined($text)) continue;
            $found[$namespace !== '' ? $namespace . '\\' . $text : $text] = $text;
        }
    }
    return $found;
};

$classify = static function (string $symbol, string $fallback = '') use ($root): array {
    if (in_array($symbol, ['self', 'static', 'parent'], true)) return ['kind' => 'keyword', 'file' => ''];
    if (strpos($symbol, 'ZendaMod\\CommerceCore\\') === 0) return ['kind' => 'legacy', 'file' => ''];
    $candidates = [$symbol];
    // A short name the file's namespace did not shadow may be a global class.
    if ($fallback !== '' && $fallback !== $symbol) $candidates[] = $fallback;
    foreach ($candidates as $candidate) {
        try {
            $exists = class_exists($candidate) || interface_exists($candidate) || trait_exists($candidate)
                || (function_exists('enum_exists') && enum_exists($candidate));
        } catch (\Throwable $error) {
            return ['kind' => 'refused', 'file' => $error->getMessage()];
        }
        if (!$exists) continue;
        $file = (string)(new ReflectionClass($candidate))->getFileName();
        if ($file === '') return ['kind' => 'builtin', 'file' => ''];
        $normalized = str_replace('\\', '/', $file);
        if (strpos($normalized, '/includes/backend/src/') !== false) return ['kind' => 'sdk', 'file' => $normalized];
        if (strpos($normalized, '/includes/commerce-core/') !== false) return ['kind' => 'legacy', 'file' => $normalized];
        return ['kind' => 'host', 'file' => $normalized];
    }
    return ['kind' => 'unresolved', 'file' => ''];
};

$phase('dependency', static function () use ($surfaces, $root, $symbolsOf, $classify, $check): void {
    $hostSymbols = [];
    foreach ($surfaces as $surface) {
        foreach ($surface['files'] as $relative) {
            $path = $root . '/' . $relative;
            if (!is_file($path)) continue;
            foreach ($symbolsOf($path) as $symbol => $fallback) {
                $classified = $classify($symbol, (string)$fallback);
                $check(
                    in_array($classified['kind'], ['sdk', 'builtin', 'keyword'], true),
                    'class resolves to the canonical SDK tree or a PHP built-in: ' . $symbol
                    . ' (' . $classified['kind'] . ') in ' . $relative
                );
                if ($classified['kind'] === 'host') $hostSymbols[$symbol] = $classified['file'];
            }
        }
    }
    // A host class outside the legacy commerce package is reported, never
    // silently accepted, so the remaining coupling stays visible.
    foreach ($hostSymbols as $symbol => $file) {
        $check(false, 'class resolves outside the SDK tree: ' . $symbol . ' (' . $file . ')');
    }
});

// ---------------------------------------------------------------------------
// 5. Authority: the real SDK runtime and the real player storage gateway.
// ---------------------------------------------------------------------------
$runtime = null;
$storage = null;
$authorityDirectory = null;
$phase('authority', static function () use ($root, &$runtime, &$storage, &$authorityDirectory, $check): void {
    $connection = new class implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
        public array $reads = [];
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchOne(string $sql, array $params = []): ?array { $this->reads[] = $sql; return null; }
        public function fetchAll(string $sql, array $params = []): array { $this->reads[] = $sql; return []; }
        public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this harness.'); }
        public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this harness.'); }
    };
    // The configuration lives in an owned temporary directory: the harness
    // never writes into the workspace and never reads the installed settings.
    $configurationDirectory = sys_get_temp_dir() . '/sdk-surface-authority-' . bin2hex(random_bytes(8));
    mkdir($configurationDirectory, 0700);
    $authorityDirectory = $configurationDirectory;
    $configuration = new \WebEngine\Backend\Config\Repository($configurationDirectory);
    $configuration->save('webengine', ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false]);
    // Commerce never works by itself: the runtime is given the authority
    // production requires, an activated universal draft with a commerce
    // contract.
    CommerceCoreDraftAuthority::activate($configuration);
    $features = new \WebEngine\Backend\Commerce\ItemCommerceFeatures(static function (string $id): object {
        if ($id === 'payments.shop') return new class { public function isActive(): bool { return false; } };
        if ($id === 'community.rewards') return new class { public function isActive(): bool { return false; } };
        if ($id === 'account.lottery') return new class { public function installed(): bool { return false; } };
        if ($id === 'account.gift_codes') return new class { public function enabled(): bool { return false; } };
        throw new RuntimeException('Synthetic unavailable provider: ' . $id);
    });
    $runtime = new \WebEngine\Backend\Commerce\ItemCommerceRuntime(
        $configuration,
        static function () use ($connection) { return $connection; },
        $root,
        'dbo',
        null,
        [],
        static function ($api) use ($features): void { $features->bind($api); }
    );
    $check($runtime instanceof \WebEngine\Backend\Omniversal\ItemCommerceInterface,
        'the item-commerce runtime is the SDK item-commerce contract');

    $webshop = $runtime->webshopApplication();
    $check($webshop instanceof \WebEngine\Backend\Commerce\Contracts\WebshopApplicationInterface,
        'the Webshop application is the shared SDK application contract');
    $market = $runtime->marketApplication();
    $check($market instanceof \WebEngine\Backend\Commerce\Contracts\MarketApplicationInterface,
        'the Item Market application is the shared SDK application contract');
    $workshop = $runtime->workshopApplication();
    $check($workshop instanceof \WebEngine\Backend\Commerce\Contracts\WorkshopApplicationInterface,
        'the Workshop application is the shared SDK application contract');

    $api = $runtime->api();
    $check($api === $runtime->api(), 'one SDK API authority per runtime');
    $check($api->features() === ['store', 'rewards', 'lottery', 'gift_codes'],
        'every commerce feature composes without resolving a provider');
    $check($runtime->tooltip() instanceof \WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService,
        'the item tooltip service composes from the SDK runtime');

    // The player storage gateway is the editor's and the player page's one door.
    $authority = new class implements \WebEngine\Backend\Database\Universal\StorageInterface {
        public array $calls = [];
        public function getCharacterInventory(string $character, ?string $account = null): ?array {
            $this->calls[] = ['inventory', $character, $account];
            return [
                'container_type' => 'inventory',
                'character' => $character,
                'account_id' => $account,
                'zen' => 0,
                'inventory_hex' => str_repeat('00', 16 * 12),
                'item_format' => 'hex16',
                'geometry' => ['width' => 8, 'height' => 15, 'item_bytes' => 16, 'offset' => 12],
                'codec' => 'hex16',
                'write_ready' => true,
                'write_block_reason' => '',
                'equipment_slots' => [],
                'bag_items' => [],
                'all_items' => [],
            ];
        }
        public function getCharacterEquipment(string $character, ?string $account = null): ?array {
            $this->calls[] = ['equipment', $character, $account];
            return [
                'container_type' => 'equipment',
                'character' => $character,
                'account_id' => $account,
                'inventory_hex' => str_repeat('00', 16 * 12),
                'item_format' => 'hex16',
                'geometry' => ['width' => 12, 'height' => 7, 'item_bytes' => 16, 'offset' => 12],
                'codec' => 'hex16',
                'write_ready' => true,
                'write_block_reason' => '',
                'equipment_slots' => [],
                'bag_items' => [],
                'all_items' => [],
            ];
        }
        public function getAccountWarehouse(string $account): ?array {
            $this->calls[] = ['warehouse', $account, null];
            return [
                'container_type' => 'warehouse',
                'account_id' => $account,
                'inventory_hex' => str_repeat('00', 16 * 50),
                'item_format' => 'hex16',
                'geometry' => ['width' => 10, 'height' => 50, 'item_bytes' => 16, 'offset' => 0],
                'codec' => 'hex16',
                'write_ready' => true,
                'write_block_reason' => '',
                'equipment_slots' => [],
                'bag_items' => [],
                'all_items' => [],
            ];
        }
        public function getExtendedWarehouse(string $account, int $vaultId = 1): ?array {
            $this->calls[] = ['ext_warehouse', $account, $vaultId];
            // An unpublished container is absent, never empty.
            if ($vaultId > 255) return null;
            return [
                'container_type' => 'ext_warehouse',
                'account_id' => $account,
                'inventory_hex' => str_repeat('00', 16 * 50),
                'item_format' => 'hex16',
                'geometry' => ['width' => 10, 'height' => 50, 'item_bytes' => 16, 'offset' => 0],
                'codec' => 'hex16',
                'write_ready' => true,
                'write_block_reason' => '',
                'equipment_slots' => [],
                'bag_items' => [],
                'all_items' => [],
            ];
        }
        public function insertItem(string $account, array $targetSpec, $itemOrRaw, ?int $targetSlot = null, array $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array {
            $this->calls[] = ['insert', $account, $targetSpec];
            return ['slot' => $targetSlot ?? 0];
        }
        public function replaceItem(string $account, array $targetSpec, int $slot, $itemOrRaw, array $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array {
            $this->calls[] = ['replace', $account, $targetSpec, $slot];
            return ['replaced' => true, 'slot' => $slot];
        }
        public function removeItem(string $account, array $sourceSpec, int $sourceSlot, ?string $expectedSerial = null): array {
            $this->calls[] = ['remove', $account, $sourceSpec, $sourceSlot, $expectedSerial];
            return ['removed' => true, 'serial' => $expectedSerial];
        }
        public function moveItem(string $account, array $sourceSpec, int $sourceSlot, array $targetSpec, ?int $targetSlot = null, array $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array {
            $this->calls[] = ['move', $account, $sourceSpec, $sourceSlot, $targetSpec];
            return ['slot' => $targetSlot ?? 0];
        }
    };
    $storage = new \WebEngine\Backend\Omniversal\PlayerStorage($authority);

    $check($storage->containers() === ['inventory', 'equipment', 'warehouse', 'ext_warehouse'],
        'the SDK names the four containers the platform can open');
    $check($storage->read('inventory', 'Account', 'Hero') !== null, 'the editor reads the character inventory');
    $check($storage->read('equipment', 'Account', 'Hero') !== null, 'the editor reads the character equipment');
    $check($storage->read('warehouse', 'Account') !== null, 'the editor reads the account warehouse');
    $check($storage->read('ext_warehouse', 'Account', '', 3) !== null, 'the editor reads the extended warehouse');
    $check($storage->read('inventory', 'Account') === null,
        'a container that needs a character is absent without one, never empty');
    $check($storage->read('ext_warehouse', 'Account', '', 999) === null,
        'an unpublished container page is absent, never empty');

    $spec = $storage->spec('ext_warehouse', 'Account', '', 4);
    $check(($spec['vault_id'] ?? 0) === 4, 'the extended warehouse spec names the vault page');
    $check($storage->spec('ext_warehouse', 'Account', '', 0)['vault_id'] === 1,
        'the extended warehouse spec never names a page below one');
    $check($storage->spec('inventory', 'Account', 'Hero')['character'] === 'Hero',
        'the inventory spec names the character');
    $check(!isset($storage->spec('warehouse', 'Account')['character']),
        'the account warehouse spec names no character');

    $storage->remove('Account', 'warehouse', '', 1, 1, '4321');
    $remove = $authority->calls[count($authority->calls) - 1];
    $check(($remove[4] ?? null) === '4321',
        'a removal names the serial it expects to find, so a changed slot is refused');
    $storage->move('Account', 'warehouse', '', 1, 2, 'inventory', 'Hero', 1, 0);
    $move = $authority->calls[count($authority->calls) - 1];
    $check(($move[4]['character'] ?? '') === 'Hero',
        'a move into the inventory names the character in the target spec');
    $check(($move[4]['type'] ?? '') === 'inventory',
        'a move names the container it moves into');

    $readiness = $storage->readiness('warehouse');
    $check(isset($readiness['status'], $readiness['reason'], $readiness['read_ready'], $readiness['write_ready'], $readiness['table']),
        'the SDK reports the authority readiness for a container');
    $check($readiness['read_ready'] === false && $readiness['reason'] !== '',
        'a container the authority cannot answer says why instead of pretending to be empty');
});

// ---------------------------------------------------------------------------
// 5b. Editor gateway: the editor's own read path through the SDK.
// ---------------------------------------------------------------------------
// The SDK facade has many accessors and this harness needs three of them, so
// the stub is generated from the interface itself: every method the editor
// does not use refuses loudly instead of silently answering.
$renderType = static function (?ReflectionType $type): string {
    if ($type === null) return '';
    if ($type instanceof ReflectionNamedType) {
        $name = $type->getName();
        if (!$type->isBuiltin() && $name !== 'mixed' && $name !== 'null') $name = '\\' . $name;
        return $name;
    }
    return (string)$type;
};
$generateStub = static function (string $className, string $interface, array $bodies) use ($renderType): string {
    $parts = [];
    foreach ((new ReflectionClass($interface))->getMethods() as $method) {
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $piece = '';
            $hint = $renderType($parameter->getType());
            if ($hint !== '') $piece .= $hint . ' ';
            if ($parameter->isVariadic()) $piece .= '...';
            $piece .= '$' . $parameter->getName();
            if (!$parameter->isVariadic() && $parameter->isDefaultValueAvailable()) {
                $piece .= ' = ' . var_export($parameter->getDefaultValue(), true);
            }
            $parameters[] = $piece;
        }
        $signature = 'public function ' . $method->getName() . '(' . implode(', ', $parameters) . ')';
        $return = $renderType($method->getReturnType());
        if ($return !== '') $signature .= ': ' . $return;
        $body = $bodies[$method->getName()] ?? ('throw new \LogicException("The harness does not provide ' . $method->getName() . '.");');
        $parts[] = $signature . ' { ' . $body . ' }';
    }
    return 'class ' . $className . ' implements \\' . $interface . ' { ' . implode(' ', $parts) . ' }';
};

$phase('editor', static function () use ($root, $runtime, $storage, $generateStub, $check): void {
    eval($generateStub('HarnessPlayerEditor',
        'WebEngine\Backend\Omniversal\PlayerEditorInterface', [
            'account' => 'return ["exists" => true, "username" => $name];',
            'characterOwner' => 'return strcasecmp($name, "FixtureHero") === 0 ? "FixtureAccount" : "AnotherAccount";',
            'characters' => 'return [["Name" => "FixtureHero", "Class" => 0, "Level" => 10]];',
            'group' => 'return ["fields" => [], "row" => []];',
        ]));
    $editor = new HarnessPlayerEditor();
    eval($generateStub('HarnessOmniversalSdk',
        'WebEngine\Backend\Omniversal\OmniversalSdkInterface', [
            'playerStorage' => 'return $GLOBALS["harnessStorage"];',
            'playerEditor' => 'return $GLOBALS["harnessEditor"];',
        ]));
    $sdk = new HarnessOmniversalSdk();
    $GLOBALS['harnessStorage'] = $storage;
    $GLOBALS['harnessEditor'] = $editor;

    $visual = new \WebEngine\Backend\Omniversal\PlayerVisual(
        $sdk,
        static function () use ($runtime) { return $runtime; },
        static function (): bool { return true; }
    );

    $capabilities = $visual->read('capabilities', []);
    $check(($capabilities['item_write'] ?? false) === true,
        'the editor capability read declares that it writes items through the SDK');
    $check(($capabilities['backup'] ?? true) === false,
        'the editor capability read declares that it never backs up');
    $check(isset($capabilities['containers']['inventory'], $capabilities['containers']['warehouse']),
        'the editor capability read carries the readiness of each container the authority published');
    $check(array_key_exists('write_ready', $capabilities['containers']['inventory'] ?? []),
        'the editor capability read reports the write readiness of a container rather than a guess');

    $inventory = $visual->read('snapshot', [
        'account' => 'FixtureAccount', 'character' => 'FixtureHero', 'type' => 'inventory',
    ]);
    $check(($inventory['resource']['type'] ?? '') === 'inventory',
        'the editor reads the character inventory through the SDK storage gateway');
    $check(($inventory['write_ready'] ?? false) === true,
        'the editor reports the write readiness the authority published for the container it read');
    $check(($inventory['expected_version'] ?? '') === hash('sha256', 'FixtureAccount|FixtureHero|inventory|' . $inventory['state']['items_hex']),
        'the editor names the version it read, so a changed container is visible');
    $check(isset($inventory['geometry']['item_bytes'], $inventory['geometry']['width'], $inventory['geometry']['height']),
        'the editor reports the verified geometry of the container it read');

    $warehouse = $visual->read('snapshot', [
        'account' => 'FixtureAccount', 'character' => '', 'type' => 'warehouse',
    ]);
    $check(($warehouse['resource']['type'] ?? '') === 'warehouse',
        'the editor reads the account warehouse through the SDK storage gateway');

    // The editor reaches every container the SDK storage gateway publishes.
    $vault = $visual->read('snapshot', [
        'account' => 'FixtureAccount', 'character' => '', 'type' => 'ext_warehouse', 'vault' => 2,
    ]);
    $check(($vault['resource']['type'] ?? '') === 'ext_warehouse',
        'the editor reads the additional vault through the SDK storage gateway');
    $check(($vault['resource']['vault'] ?? 0) === 2,
        'the additional vault read names the page it read');
    $check(($vault['geometry']['item_bytes'] ?? 0) === 16,
        'the additional vault read carries the verified geometry');
    $check(($vault['write_ready'] ?? false) === true,
        'the additional vault read reports the write readiness the authority published');

    // Two pages of the same account are two different versions.
    $otherVault = $visual->read('snapshot', [
        'account' => 'FixtureAccount', 'character' => '', 'type' => 'ext_warehouse', 'vault' => 3,
    ]);
    $check(($vault['expected_version'] ?? '') !== ($otherVault['expected_version'] ?? ''),
        'two vault pages are two versions of the same account');

    // A page the deployment does not publish is refused by the authority.
    $unpublished = '';
    try {
        $visual->read('snapshot', ['account' => 'FixtureAccount', 'character' => '', 'type' => 'ext_warehouse', 'vault' => 999]);
    } catch (\DomainException $error) {
        $unpublished = $error->getMessage();
    }
    $check($unpublished !== '', 'the editor refuses a vault page the deployment does not publish');

    // An invalid page is refused before any storage read.
    $invalidPage = '';
    try {
        $visual->read('snapshot', ['account' => 'FixtureAccount', 'character' => '', 'type' => 'ext_warehouse', 'vault' => 0]);
    } catch (\InvalidArgumentException $error) {
        $invalidPage = $error->getMessage();
    }
    $check($invalidPage !== '', 'the editor refuses an invalid vault page: ' . $invalidPage);

    // A container the SDK does not know at all is still refused.
    $refused = '';
    try {
        $visual->read('snapshot', ['account' => 'FixtureAccount', 'character' => '', 'type' => 'unknown_container']);
    } catch (\DomainException $error) {
        $refused = $error->getMessage();
    }
    $check($refused !== '', 'the editor refuses a container its adaptation does not prove');
    $check(stripos($refused, 'not enabled') !== false,
        'the editor names why it refuses the container: ' . $refused);

    // The editor exposes the additional vault through the same SDK snapshot.
    $editorView = (string)file_get_contents($root . '/admincp/inc/omnidragon-editor.php');
    $check(strpos($editorView, 'data-omnidragon-vault') !== false,
        'the editor renders the additional vault action');
    $editorScript = (string)file_get_contents($root . '/admincp/js/omnidragon-editor.js');
    $check(strpos($editorScript, "'ext_warehouse'") !== false,
        'the editor requests the additional vault through the SDK snapshot');
    $check(strpos($editorScript, "type: 'ext_warehouse'") !== false,
        'the editor asks the SDK snapshot for the extended warehouse');

    // A character of another account is refused before any storage read.
    $ownerRefused = '';
    try {
        $visual->read('snapshot', [
            'account' => 'FixtureAccount', 'character' => 'SomeoneElse', 'type' => 'inventory',
        ]);
    } catch (\DomainException $error) {
        $ownerRefused = $error->getMessage();
    }
    $check($ownerRefused !== '', 'the editor refuses a character the account does not own: ' . $ownerRefused);
});

// ---------------------------------------------------------------------------
// 5c. Commerce contract continuity.
// ---------------------------------------------------------------------------
// Every surface above resolves one commerce contract. The contract is reviewed
// data bound to the universal mappings, so a draft replacement that dropped it
// would leave the Webshop, the Item Market, the Workshop and every warehouse
// and inventory surface without it. This layer proves the reviewed contract
// survives a replacement, that a replacement that cannot keep it is refused
// with a reason, and that a missing contract is refused with the remedy.
$phase('contract', static function () use ($check): void {
    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_DB_2_NAME' => 'SyntheticAccounts', 'SQL_USE_2_DB' => true];
    $commerce = \WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu');
    $commerce['mappings']['account']['table'] = 'SiteAccounts';
    $commerce['mappings']['account']['key'] = 'LoginName';
    $commerce['mappings']['status']['table'] = 'SessionState';
    $commerce['mappings']['status']['key'] = 'LoginName';
    $commerce['mappings']['character']['table'] = 'Heroes';
    $commerce['mappings']['character']['owner'] = 'OwnerLogin';
    $commerce['mappings']['warehouse']['table'] = 'Vaults';
    $commerce['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo', 'table' => 'Heroes', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character', 'maximum' => 2000000000, 'active' => true]];
    $bindings = [
        'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
        'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
        'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
    ];
    $contract = ['version' => 1, 'target' => \WebEngine\Backend\Game\AutoDraftRuntime::target($site), 'mappings' => [], 'catalog' => [],
        'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal'];
    foreach ($bindings as $entity => [$table, $connection, $fields]) {
        $contract['mappings'][$table] = $commerce['mappings'][$entity]['table'];
        $columns = [];
        foreach ($fields as $field => $key) { $contract['mappings'][$key] = $commerce['mappings'][$entity][$field]; $columns[$key] = ['label' => $field]; }
        if ($entity === 'account') foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) { $contract['mappings'][$key] = $column; $columns[$key] = ['label' => $column]; }
        $contract['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
    }
    $contract['commerce'] = $commerce;

    // The metadata the draft check reads. Each mapped column carries the type
    // its role declares, and a blob column carries its declared geometry.
    $mapped = \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::fromContract($contract, $site);
    $typeOf = static function (string $key): string {
        $binary = ['_CLMN_CHR_INV_', '_CLMN_CHR_MAGIC_L_', '_CLMN_CHR_QUEST_'];
        $numeric = ['_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_ZEN_', '_CLMN_MEMBID_',
            '_CLMN_CHR_RSTS_', '_CLMN_CHR_GRSTS_', '_CLMN_CONNSTAT_', '_CLMN_BLOCCODE_'];
        if (in_array($key, $binary, true)) return 'varbinary';
        if (in_array($key, $numeric, true)) return 'int';
        return 'varchar';
    };
    $geometry = [];
    foreach ($mapped['mappings'] as $entity => $map) {
        if ($entity === 'ext_warehouse' && empty($map['enabled'])) continue;
        $logical = $map['database'] === 'account' ? 'Me_MuOnline' : 'MuOnline';
        if (isset($map['binary']) && is_string($map['binary']) && $map['binary'] !== '') {
            $geometry[$logical . '|' . $map['table'] . '|' . $map['binary']] = $map['slots'] * $mapped['item_bytes'];
        }
    }
    $rows = [];
    foreach ($contract['catalog'] as $group) {
        $table = $contract['mappings'][$group['table']['key']];
        foreach ($group['columns'] as $key => $column) {
            $name = $contract['mappings'][$key];
            $identity = $group['connection'] . '|' . $table . '|' . $name;
            $rows[$identity] = ['connection' => $group['connection'], 'table_name' => $table, 'column_name' => $name,
                'data_type' => $typeOf($key), 'max_length' => $geometry[$identity] ?? 50];
        }
    }
    foreach ($mapped['mappings'] as $entity => $map) {
        if ($entity === 'ext_warehouse' && empty($map['enabled'])) continue;
        $logical = $map['database'] === 'account' ? 'Me_MuOnline' : 'MuOnline';
        foreach ($map as $field => $name) {
            if (!is_string($name) || $name === '') continue;
            if (in_array($field, ['database', 'schema', 'table', 'slots', 'width', 'height', 'offset', 'enabled', 'normal_slots'], true)) continue;
            $identity = $logical . '|' . $map['table'] . '|' . $name;
            if (isset($rows[$identity])) continue;
            $rows[$identity] = ['connection' => $logical, 'table_name' => $map['table'], 'column_name' => $name,
                'data_type' => $field === 'binary' ? 'varbinary' : 'varchar',
                'max_length' => $field === 'binary' ? $map['slots'] * $mapped['item_bytes'] : 50];
        }
    }
    $metadata = ['MuOnline' => [], 'Me_MuOnline' => []];
    foreach ($rows as $row) {
        $metadata[$row['connection']][] = ['table_name' => $row['table_name'], 'column_name' => $row['column_name'],
            'data_type' => $row['data_type'], 'max_length' => $row['max_length']];
    }
    $fetch = static function (string $connection) use (&$metadata): array { return $metadata[$connection] ?? []; };

    $directory = sys_get_temp_dir() . '/sdk-surface-contract-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $repo = new \WebEngine\Backend\Config\Repository($directory);
        $site['game_autodraft']['draft'] = $contract;
        $repo->save('webengine', $site);
        $runtime = new \WebEngine\Backend\Game\AutoDraftRuntime($repo);

        // A replacement draft keeps the reviewed commerce contract.
        $replacement = $contract;
        unset($replacement['commerce']);
        $runtime->stage($replacement, $runtime->revision());
        $stored = $repo->json('webengine')['game_autodraft']['draft'];
        $check(is_array($stored['commerce'] ?? null),
            'A replacement draft keeps the reviewed commerce contract');
        $check(($stored['commerce']['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
            'The kept commerce contract keeps its reviewed identifiers');

        // A replacement that cannot keep it is refused, and nothing is staged.
        $conflicting = $replacement;
        $conflicting['mappings']['_TBL_CHR_'] = 'DifferentHeroes';
        $before = $repo->json('webengine');
        $refused = '';
        try {
            $runtime->stage($conflicting, $runtime->revision());
        } catch (\DomainException $error) {
            $refused = $error->getMessage();
        }
        $check($refused !== '', 'A replacement that cannot keep the reviewed commerce contract is refused');
        $check(strpos($refused, 'Stage the commerce contract again') !== false,
            'The refusal names the action the operator must take');
        $check($repo->json('webengine') === $before, 'A refused replacement leaves the stored draft unchanged');

        // The active contract is a preservation source when the draft lost it.
        $active = $repo->json('webengine');
        $active['game_autodraft']['active'] = $contract;
        $active['game_autodraft']['draft'] = $contract;
        unset($active['game_autodraft']['draft']['commerce']);
        $repo->save('webengine', $active);
        $runtime = new \WebEngine\Backend\Game\AutoDraftRuntime($repo);
        $runtime->stage($contract, $runtime->revision());
        $stored = $repo->json('webengine')['game_autodraft']['draft'];
        $check(is_array($stored['commerce'] ?? null),
            'The active contract keeps a commerce contract that the draft lost');

        // A contract without the extension is refused, and the refusal is actionable.
        $missing = $contract;
        unset($missing['commerce']);
        $message = '';
        try {
            \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::fromContract($missing, $site);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check(strpos($message, 'Missing Universal SDK commerce contract.') === 0,
            'A missing commerce contract is refused by name');
        $check(strpos($message, 'Import the commerce contract into the universal draft') !== false,
            'The refusal names the remedy');
        $check(strpos($message, 'Webshop') !== false && strpos($message, 'Player Item Market') !== false
            && strpos($message, 'Workshop') !== false && strpos($message, 'warehouse and inventory') !== false,
            'The refusal names the surfaces the commerce contract unblocks');

        // An activated contract without the extension fails closed with the
        // same actionable guidance, never with a legacy fallback.
        $closed = $repo->json('webengine');
        $closed['game_autodraft']['active'] = $missing;
        $repo->save('webengine', $closed);
        $runtimeMessage = '';
        try {
            \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::settings($repo, []);
        } catch (\DomainException $error) {
            $runtimeMessage = $error->getMessage();
        }
        $check(strpos($runtimeMessage, 'Commerce is not configured.') === 0,
            'An activated contract without a commerce contract fails closed');
        $check(strpos($runtimeMessage, 'Server Modes, Universal website draft') !== false,
            'The closed runtime names the universal draft step');
        $check(strpos($runtimeMessage, 'import the commerce contract into the draft') !== false,
            'The closed runtime names the action to take');
        $check(strpos($runtimeMessage, 'Legacy Commerce Core mappings cannot override the activated draft') !== false,
            'The closed runtime says the legacy mappings cannot override the draft');

        // The guidance is for an owner. A player is given the ordinary outage
        // sentence and nothing about the deployment.
        $classified = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify(
            new \WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException('Commerce is not configured.')
        );
        $check($classified->playerMessage() === null,
            'A player is given no sentence about an unconfigured commerce');
        $check(\WebEngine\Backend\Commerce\Api\CommerceFailure::status($classified) === 503,
            'An unconfigured commerce answers as an unavailable service');

        // Commerce never works by itself. With no activated draft at all the
        // runtime refuses instead of falling back to the legacy settings.
        $noDraft = $repo->json('webengine');
        unset($noDraft['game_autodraft']['active'], $noDraft['game_autodraft']['draft']);
        $repo->save('webengine', $noDraft);
        $noDraftMessage = '';
        try {
            \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::settings($repo, ['enabled' => true]);
        } catch (\DomainException $error) {
            $noDraftMessage = $error->getMessage();
        }
        $check($noDraftMessage !== '', 'Commerce refuses to work without an activated universal draft');
        $check(strpos($noDraftMessage, 'universal draft is the only authority') !== false,
            'The refusal names the universal draft as the only authority: ' . $noDraftMessage);
        $check(strpos($noDraftMessage, 'Legacy Commerce Core settings cannot configure commerce by themselves') !== false,
            'The refusal says the legacy settings cannot configure commerce by themselves');

        // A draft that cannot serve commerce is refused before it becomes the
        // runtime authority, so the operator never activates a broken draft.
        $repo->save('commerce-core', ['enabled' => true]);
        $stored = $repo->json('webengine');
        $stored['game_autodraft']['draft'] = $missing;
        $repo->save('webengine', $stored);
        $runtime = new \WebEngine\Backend\Game\AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check(!$report['ok'], 'A draft without a commerce contract fails the draft check');
        $check(in_array('This draft has no commerce contract. Import the commerce contract into the draft and check again before activating: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces cannot resolve a commerce contract without it.', $report['errors'], true),
            'The draft check names the missing contract and the remedy before activation: ' . implode(' | ', $report['errors']));
        $before = $repo->json('webengine');
        $refused = '';
        try {
            $runtime->activate($runtime->revision(), $fetch);
        } catch (\DomainException $error) {
            $refused = $error->getMessage();
        }
        $check($refused !== '', 'A draft that cannot serve commerce is refused activation');
        $check($repo->json('webengine') === $before, 'A refused activation leaves the active contract unchanged');

        // A deployment that switched commerce off is warned, not blocked.
        $repo->save('commerce-core', ['enabled' => false]);
        $runtime = new \WebEngine\Backend\Game\AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check($report['ok'], 'A deployment with commerce switched off may still activate a commerce-less draft');
        $check(strpos(implode(' | ', $report['warnings']), 'This draft has no commerce contract.') !== false,
            'A deployment with commerce switched off is warned about the commerce gap');

        // A deployment that never configured commerce is warned, not blocked.
        $repo->save('commerce-core', []);
        $runtime = new \WebEngine\Backend\Game\AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check($report['ok'], 'A deployment that never enabled commerce may still activate a commerce-less draft');
        $check(strpos(implode(' | ', $report['warnings']), 'This draft has no commerce contract.') !== false,
            'A deployment that never enabled commerce is still warned about the commerce gap');

        // The administration workspace names the cause instead of hiding it.
        $module = (string)file_get_contents(dirname(__DIR__, 2) . '/admincp/modules/commerce_core.php');
        $check(strpos($module, 'Commerce Core data is unavailable. Check the Core setup and database permissions.') === false,
            'The administration workspace no longer replaces the cause with a generic instruction');
    } finally {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) @rmdir($item->getPathname());
            else @unlink($item->getPathname());
        }
        @rmdir($directory);
    }
});

// ---------------------------------------------------------------------------
// 5d. SDK ownership of the codecs and the packing engine.
// ---------------------------------------------------------------------------
// The item codecs and the 2D packing engine decide how a byte of an item is
// laid out and where it may sit. They belong to the SDK, so the SDK's own
// storage and codec machinery must not reach into the commerce domain for
// them, and a queued delivery must keep the fingerprint it was signed with.
$phase('sdk-ownership', static function () use ($root, $check): void {
    $exists = static function (string $class): bool {
        return class_exists($class) || interface_exists($class);
    };
    foreach ([
        'WebEngine\\Backend\\Omniversal\\Items\\ItemCodecInterface' => 'item codec contract',
        'WebEngine\\Backend\\Omniversal\\Items\\ItemFields' => 'item field normalizer',
        'WebEngine\\Backend\\Omniversal\\Items\\Hex10ByteCodec' => '10-byte item codec',
        'WebEngine\\Backend\\Omniversal\\Items\\Hex16ByteCodec' => '16-byte item codec',
        'WebEngine\\Backend\\Omniversal\\Items\\Hex25ByteCodec' => '25-byte item codec',
        'WebEngine\\Backend\\Omniversal\\Items\\Hex32ByteCodec' => '32-byte item codec',
        'WebEngine\\Backend\\Omniversal\\Items\\ItemCodecCatalog' => 'item codec catalogue',
        'WebEngine\\Backend\\Omniversal\\Storage\\GridMapService' => '2D packing engine',
    ] as $class => $label) {
        $check($exists($class), 'The Omniversal SDK owns the ' . $label);
        if (!$exists($class)) continue;
        $file = str_replace('\\', '/', (string)(new ReflectionClass($class))->getFileName());
        $check(strpos($file, '/includes/backend/src/Omniversal/') !== false,
            'The ' . $label . ' implementation lives in the Omniversal SDK tree');
    }

    // The commerce-domain names keep one identity and resolve to the SDK owner.
    foreach ([
        'WebEngine\\Backend\\Commerce\\Contracts\\ItemCodecInterface' => 'item codec contract',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\ItemFields' => 'item field normalizer',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\Hex10ByteCodec' => '10-byte item codec',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\Hex16ByteCodec' => '16-byte item codec',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\Hex25ByteCodec' => '25-byte item codec',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\Hex32ByteCodec' => '32-byte item codec',
        'WebEngine\\Backend\\Commerce\\Domain\\Items\\ItemCodecCatalog' => 'item codec catalogue',
        'WebEngine\\Backend\\Commerce\\Domain\\Storage\\GridMapService' => '2D packing engine',
    ] as $class => $label) {
        $check($exists($class), 'The commerce-domain name still resolves: ' . $class);
        if (!$exists($class)) continue;
        $file = str_replace('\\', '/', (string)(new ReflectionClass($class))->getFileName());
        $check(strpos($file, '/includes/backend/src/Omniversal/') !== false,
            'The commerce-domain name resolves to the Omniversal SDK owner: ' . $label);
    }

    // The SDK's own storage and codec machinery names no commerce-domain class.
    foreach ([
        'includes/backend/src/Database/Universal/ItemCodecFramework.php',
        'includes/backend/src/Database/Universal/UniversalStorageEngine.php',
    ] as $relative) {
        $source = (string)file_get_contents($root . '/' . $relative);
        $check(strpos($source, 'WebEngine\\Backend\\Commerce\\Domain\\Items\\') === false,
            'The SDK machinery resolves no commerce-domain item class: ' . $relative);
        $check(strpos($source, 'WebEngine\\Backend\\Commerce\\Domain\\Storage\\') === false,
            'The SDK machinery resolves no commerce-domain storage class: ' . $relative);
        $check(strpos($source, 'WebEngine\\Backend\\Omniversal\\Items\\') !== false
            || strpos($source, 'WebEngine\\Backend\\Omniversal\\Storage\\') !== false,
            'The SDK machinery names the canonical SDK types: ' . $relative);
    }

    // A delivery that is already queued keeps the codec identity it was
    // signed with, so the idempotency of a pending delivery is unchanged.
    $coordinatorClass = new ReflectionClass(\WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator::class);
    $coordinator = $coordinatorClass->newInstanceWithoutConstructor();
    $codecProperty = $coordinatorClass->getProperty('codec');
    $codecProperty->setAccessible(true);
    $identity = $coordinatorClass->getMethod('codecFingerprintIdentity');
    $identity->setAccessible(true);
    foreach (['Hex10ByteCodec', 'Hex16ByteCodec', 'Hex25ByteCodec', 'Hex32ByteCodec'] as $name) {
        $codecClass = new ReflectionClass('WebEngine\\Backend\\Omniversal\\Items\\' . $name);
        $codecProperty->setValue($coordinator, $codecClass->newInstanceWithoutConstructor());
        $check($identity->invoke($coordinator) === 'ZendaMod\\CommerceCore\\Domain\\Items\\' . $name,
            'A queued delivery keeps its historical codec fingerprint: ' . $name);
    }
});

// ---------------------------------------------------------------------------
// 6. Wiring: the real page modules run against the real SDK container.
// ---------------------------------------------------------------------------
if (!defined('access')) define('access', 'fixture');
if (!defined('__BASE_URL__')) define('__BASE_URL__', 'https://fixture.invalid/');
if (!defined('__PATH_TEMPLATE_ROOT__')) define('__PATH_TEMPLATE_ROOT__', $root . '/templates/default/');
if (!defined('__PATH_TEMPLATE_IMG__')) define('__PATH_TEMPLATE_IMG__', __BASE_URL__ . 'templates/default/img/');
if (!defined('__PATH_TEMPLATE_CSS__')) define('__PATH_TEMPLATE_CSS__', __BASE_URL__ . 'templates/default/css/');
if (!defined('__PATH_TEMPLATE_JS__')) define('__PATH_TEMPLATE_JS__', __BASE_URL__ . 'templates/default/js/');

$GLOBALS['fixtureMessages'] = [];
$GLOBALS['fixtureRuntime'] = $runtime;
if (!function_exists('csrf_token')) {
    function csrf_token() {
        if (!is_string($_SESSION['csrf_token'] ?? null)) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }
}
if (!function_exists('csrf_validate')) { function csrf_validate() { return true; } }
if (!function_exists('csrf_field')) {
    function csrf_field() { return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">'; }
}
if (!function_exists('isLoggedIn')) { function isLoggedIn() { return true; } }
if (!function_exists('message')) {
    function message($type, $text) { $GLOBALS['fixtureMessages'][] = ['type' => $type, 'text' => $text]; }
}
if (!function_exists('redirect')) {
    function redirect($one, $two) { throw new RuntimeException('Unexpected redirect in a read-only harness.'); }
}
if (!function_exists('backend')) {
    function backend() {
        return new class {
            public function root() { return $GLOBALS['fixtureRuntime'] instanceof \WebEngine\Backend\Commerce\ItemCommerceRuntime
                ? dirname(__DIR__, 2) . '/' : ''; }
            public function omniversalSdk() { return $this; }
            public function itemCommerce() { return $GLOBALS['fixtureRuntime']; }
            /**
             * The service container the commerce surfaces reach through.
             *
             * The commerce API is the one the SDK runtime published, so a
             * surface that asks for it is served by the SDK and not by a
             * second composition of its own.
             */
            public function services() {
                return new class {
                    public function get(string $id): object {
                        if ($id === 'commerce.api') return $GLOBALS['fixtureRuntime']->api();
                        if ($id === 'rate_limiter') return new class { public function consume(string $key, int $limit, int $window): bool { return true; } };
                        throw new RuntimeException('Synthetic unavailable service: ' . $id);
                    }
                    public function has(string $id): bool {
                        try { $this->get($id); return true; } catch (Throwable $error) { return false; }
                    }
                };
            }
        };
    }
}

$drivePage = static function (string $file, array $query = []): array {
    $_SESSION = ['username' => 'FixturePlayer', 'userid' => 7, 'language_display' => 'en'];
    $_GET = $query;
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $GLOBALS['fixtureMessages'] = [];
    ob_start();
    try {
        require $file;
    } catch (\Throwable $error) {
        ob_end_clean();
        throw $error;
    }
    return [(string)ob_get_clean(), $GLOBALS['fixtureMessages']];
};

$phase('wiring', static function () use ($root, $drivePage, $check): void {
    foreach ([
        'Webshop' => $root . '/modules/usercp/webshop.php',
        'Player Item Market' => $root . '/modules/usercp/itemmarket.php',
        'Workshop' => $root . '/modules/usercp/workshop.php',
        'Player warehouse' => $root . '/modules/usercp/warehouse.php',
        'VIP store' => $root . '/modules/usercp/vipshop.php',
        'Vote shop' => $root . '/modules/usercp/voteshop.php',
        'Gift codes' => $root . '/modules/usercp/giftcode.php',
        'Lottery' => $root . '/modules/lottery.php',
        'Character market' => $root . '/modules/character-market.php',
    ] as $label => $page) {
        $before = count($GLOBALS['fixtureMessages']);
        $markup = '';
        $messages = [];
        try {
            [$markup, $messages] = $drivePage($page);
        } catch (\Throwable $error) {
            $check(false, 'the ' . $label . ' page runs without an unhandled failure: ' . $error->getMessage());
            continue;
        }
        $check(true, 'the ' . $label . ' page runs through the SDK container');
        $check(strlen($markup) > 0 || count($messages) > 0,
            'the ' . $label . ' page answers the request');
        // A page never shows a driver message.
        $told = implode(' ', array_column($messages, 'text'));
        $check(stripos($told, 'SQLSTATE') === false && stripos($told, 'driver detail') === false,
            'the ' . $label . ' page keeps a driver message away from the player');
    }
});

// ---------------------------------------------------------------------------
// 7. Presentation: the real templates render against SDK-owned classes.
// ---------------------------------------------------------------------------
$renderTemplate = static function (string $file, array $context): string {
    $render = static function () use ($file, $context): string {
        extract($context, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } finally {
            $markup = (string)ob_get_clean();
        }
        return $markup;
    };
    return $render();
};

// A template that renders with a warning is not a clean render: the warning is
// reported as a failure instead of scrolling past.
$renderClean = static function (string $file, array $context) use ($renderTemplate): array {
    $warnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
        $warnings[] = $message;
        return true;
    });
    try {
        $markup = $renderTemplate($file, $context);
        $error = null;
    } catch (\Throwable $thrown) {
        $markup = '';
        $error = $thrown->getMessage() . ' @ ' . $thrown->getFile() . ':' . $thrown->getLine();
    } finally {
        restore_error_handler();
    }
    return [$markup, $warnings, $error];
};

$phase('presentation', static function () use ($root, $runtime, $renderTemplate, $renderClean, $check): void {
    $webshopApplication = $runtime->webshopApplication();
    $marketApplication = $runtime->marketApplication();

    // The Webshop view: the controller's contract, expressed as data.
    [$webshopMarkup, $webshopWarnings, $webshopError] = $renderClean($root . '/templates/default/inc/webshop.php', [
        'webshopApplication' => $webshopApplication,
        'isPublicRoute' => false,
        'username' => 'FixturePlayer',
        'isOnline' => true,
        'activeTab' => 'catalog',
        'webshopSettings' => ['enable_catalog' => true, 'enable_packages' => true, 'enable_custom_maker' => true, 'maker_max_level' => 15],
        'activeCurrencies' => ['WCOINC' => ['name' => 'W Coin']],
        'vaultSummary' => ['vaults' => [['vault_number' => 0, 'label' => 'Vault #0']], 'selected' => 0, 'active_vault' => 0],
        'vaultLookupFailed' => false,
        'categoriesData' => ['flat' => [['id' => 1, 'name' => 'Swords', 'icon' => 'fa-khanda', 'parent_id' => null]]],
        'catalogData' => ['items' => [[
            'id' => 1,
            'title' => 'Fixture Blade',
            'name' => 'Fixture Blade',
            'item_group' => 0,
            'item_index' => 0,
            'image' => '',
            'category_id' => 1,
            'category_name' => 'Swords',
            'quality' => 'normal',
            'details' => ['quality' => 'normal'],
            'currency_code' => 'WCOINC',
            'base_price' => 1500,
            'current_price' => 1500,
            'calculated_price' => 1500,
            'limits' => ['min_level' => 0, 'max_level' => 15, 'max_additional' => 7, 'is_stackable' => false, 'stack_sizes' => [1], 'allow_skill' => false],
            'sale_options' => ['level' => 0, 'excellent' => 0, 'stack_size' => 1],
        ]], 'total' => 1, 'page' => 1, 'per_page' => 24, 'total_pages' => 1],
        'packagesList' => [],
        'customPreview' => null,
        'ordersList' => [],
        'itemGroups' => [],
    ]);
    $check($webshopError === null, 'the Webshop template renders without a failure (' . (string)$webshopError . ')');
    $check(strlen($webshopMarkup) > 500, 'the Webshop template renders its page');
    $check($webshopWarnings === [], 'the Webshop template renders without a warning (' . implode('; ', $webshopWarnings) . ')');
    $check(strpos($webshopMarkup, 'data-webshop-root') !== false, 'the Webshop template renders its storefront root');
    $check(strpos($webshopMarkup, 'commerce-images.js') !== false,
        'the Webshop template renders the item artwork script through the SDK resolver');
    $check(strpos($webshopMarkup, 'Fixture Blade') !== false,
        'the Webshop template renders a catalog card from the SDK view model');
    $categoryMap = \WebEngine\Backend\Commerce\Domain\Webshop\CategoryIcon::mapFor([
        ['id' => 1, 'name' => 'Swords', 'icon' => 'fa-khanda', 'parent_id' => null],
    ]);
    $check(($categoryMap[1] ?? '') === 'fa-solid fa-khanda',
        'the SDK resolves the category picture through the canonical resolver');
    $check(strpos($webshopMarkup, 'Ancient Type') !== false,
        'the Webshop template renders the ancient options through the SDK vocabulary');
    $check(strpos($webshopMarkup, 'name="idempotency_key"') !== false,
        'the Webshop template renders the idempotency key the SDK application issued');

    // The Item Market view.
    [$marketMarkup, $marketWarnings, $marketError] = $renderClean($root . '/templates/default/inc/item-market.php', [
        'marketApplication' => $marketApplication,
        'tooltipService' => $runtime->tooltip(),
        'activeTab' => 'browse',
        'marketConfig' => $marketApplication->limits(),
        'selectedVault' => 0,
        'isActiveVault' => true,
        'vaultSummary' => ['vaults' => [['vault_number' => 0, 'label' => 'Vault #0']], 'selected' => 0, 'active_vault' => 0],
        'browseData' => ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 24, 'total_pages' => 1],
        'categories' => [],
        'excDefinitions' => [],
        'myActiveListings' => [],
        'myExpiredListings' => [],
        'mySoldListings' => [],
        'myPurchases' => [],
        'storageGrid' => null,
        'activeFiltersCount' => 0,
    ]);
    $check($marketError === null, 'the Item Market template renders without a failure (' . (string)$marketError . ')');
    $check(strlen($marketMarkup) > 500, 'the Item Market template renders its page');
    $check($marketWarnings === [], 'the Item Market template renders without a warning (' . implode('; ', $marketWarnings) . ')');
    $check(strpos($marketMarkup, 'commerce-images.js') !== false,
        'the Item Market template renders the item artwork script through the SDK resolver');

    // The Workshop view, which renders its own card partial.
    [$workshopMarkup, $workshopWarnings, $workshopError] = $renderClean($root . '/templates/default/inc/workshop.php', [
        'workshopView' => [
            'recipe' => null,
            'active_tab' => 'recipes',
            'payload' => ['slots' => [], 'bindings' => [], 'character' => ''],
            'warehouse' => ['items' => [], 'width' => 8, 'height' => 15],
            'recipe_cards' => [],
            'recipe_card' => null,
            'receipt' => null,
        ],
    ]);
    $check($workshopError === null, 'the Workshop template renders without a failure (' . (string)$workshopError . ')');
    $check(strlen($workshopMarkup) > 500, 'the Workshop template renders its page');
    $check($workshopWarnings === [], 'the Workshop template renders without a warning (' . implode('; ', $workshopWarnings) . ')');
    $check(strpos($workshopMarkup, 'commerce-images.js') !== false,
        'the Workshop template renders the item artwork script through the SDK resolver');

    // The player warehouse view.
    [$warehouseMarkup, $warehouseWarnings, $warehouseError] = $renderClean($root . '/templates/default/inc/warehouse.php', [
        'vaultSummary' => ['vaults' => [['vault_number' => 0, 'label' => 'Vault #0']], 'selected' => 0, 'active_vault' => 0],
        'vaultInspection' => ['items' => [], 'width' => 10, 'height' => 50, 'vault_number' => 0],
        'currentVault' => 0,
        'activeInGameVault' => 0,
        'isActiveGame' => true,
        'selectedVault' => 0,
        'isOnline' => true,
        'isLocked' => false,
        'freeSlots' => 500,
        'totalSlots' => 500,
    ]);
    $check($warehouseError === null, 'the player warehouse template renders without a failure (' . (string)$warehouseError . ')');
    $check(strlen($warehouseMarkup) > 200, 'the player warehouse template renders its page');
    $check($warehouseWarnings === [], 'the player warehouse template renders without a warning (' . implode('; ', $warehouseWarnings) . ')');
});

// ---------------------------------------------------------------------------
// 8. One table set, one geometry: the measured container is the only one.
// ---------------------------------------------------------------------------
// The player warehouse page and the OmniDragon Editor read the same column.
// The commerce contract used to carry a geometry of its own, copied from a
// profile preset, so a deployment whose vault column holds a different number
// of cells than the preset assumed ended up with two authorities over one
// table: the SDK read the column the authority measured, the contract read
// the one the preset described, and the reviewed contract could never be
// accepted against the live schema. The measurement is now the only geometry.
$phase('storage-geometry-authority', static function () use ($check): void {
    $measured = new \WebEngine\Backend\Database\Universal\CapabilityRegistry([
        'storage_readiness' => [
            'warehouse' => [
                'item_bytes' => 16, 'column_bytes' => 3840,
                'slots' => 240, 'normal_slots' => 120, 'width' => 8, 'height' => 30,
                'read_ready' => true, 'write_ready' => true, 'status' => 'verified',
            ],
        ],
        'item_format' => ['item_bytes' => 16, 'codec' => 'muemu-16', 'status' => 'verified'],
    ]);
    $geometry = \WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry::resolve($measured, 'warehouse');
    $check($geometry !== null && $geometry['slots'] === 240 && $geometry['height'] === 30,
        'the authority publishes the measured vault geometry');
    $check(\WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry::resolve(null, 'warehouse') === null,
        'a deployment the authority never measured publishes no geometry');

    // The reviewed contract carries the measured geometry, so it describes the
    // table set that really exists.
    $contract = CommerceCoreDraftAuthority::contract(['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false]);
    $candidate = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::template($contract, ['profile' => 'muemu'], $measured);
    $check($candidate['mappings']['warehouse']['slots'] === 240 && $candidate['mappings']['warehouse']['height'] === 30,
        'the reviewed contract carries the measured vault geometry');
    $check($candidate['mappings']['warehouse']['normal_slots'] === 120,
        'the usable region of the measured vault is the first 120 cells');
    $check($candidate['item_bytes'] === 16 && $candidate['codec'] === 'muemu-16',
        'the reviewed contract carries the confirmed item format');

    // A container whose contract contradicts the measurement refuses to open,
    // and it says what has to change.
    $settings = \WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu');
    $settings['game_database'] = 'SyntheticGame';
    $settings['account_database'] = 'SyntheticGame';
    $settings['enabled'] = true;
    $settings['format_verified'] = true;
    $settings['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo',
        'table' => 'Character', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character',
        'maximum' => 2000000000, 'active' => true]];
    $connection = new class implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchOne(string $sql, array $params = []): ?array { return null; }
        public function fetchAll(string $sql, array $params = []): array { return []; }
        public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this harness.'); }
        public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this harness.'); }
    };
    $stale = \WebEngine\Backend\Database\Universal\Commerce\AdapterFactory::create($connection, $settings, [], $measured);
    $refused = '';
    try { $stale->storage('warehouse')->read('Tester'); }
    catch (\WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException $error) { $refused = $error->getMessage(); }
    $check($refused !== '', 'a container whose contract contradicts the measurement refuses to open');
    $check(strpos($refused, 're-import the commerce contract') !== false,
        'the refusal names the draft step that repairs it');

    // A deployment the authority never measured is untouched.
    $unmeasured = \WebEngine\Backend\Database\Universal\Commerce\AdapterFactory::create($connection, $settings, []);
    $check($unmeasured->publishedGeometry('warehouse') === null,
        'a deployment without a measurement has no geometry to contradict');
});

// ---------------------------------------------------------------------------
// 9. One offline proof: the rule is implemented once.
// ---------------------------------------------------------------------------
// A commerce write may only touch a game row while the account is provably
// offline. The commerce path and the SDK path used to carry their own copy of
// that rule, and the two copies disagreed on two edge cases: an activity flag
// that could not be read, and a disconnect timestamp from the future. The rule
// now lives in the SDK, and both paths gather evidence and ask it.
$phase('offline-proof-authority', static function () use ($root, $check): void {
    $proof = \WebEngine\Backend\Omniversal\Accounts\OfflineProof::class;
    $check(class_exists($proof), 'the offline rule is an SDK class');

    // Both readers ask the same rule, and neither carries a copy of it.
    foreach ([
        'includes/backend/src/Database/Universal/Commerce/MssqlOnlineStatusVerifier.php',
        'includes/backend/src/Database/Universal/UniversalMutationGateway.php',
    ] as $reader) {
        $source = (string)file_get_contents($root . '/' . $reader);
        $check(strpos($source, 'OfflineProof::') !== false,
            'the offline reader asks the shared rule: ' . basename($reader));
        $check(strpos($source, '(string)$seconds') === false,
            'the offline reader carries no second copy of the grace rule: ' . basename($reader));
    }

    // The two cases that used to disagree refuse on both sides.
    $proven = ['status_records' => 1, 'online' => 0, 'elapsed_seconds' => 120, 'active' => false, 'unreadable' => false];
    $check($proof::isProvenOffline($proven, 60), 'one offline record past the grace period proves the account is offline');
    $future = $proven; $future['elapsed_seconds'] = -120;
    $check(!$proof::isProvenOffline($future, 60), 'a disconnect timestamp from the future does not prove the grace elapsed');
    $unreadable = $proven; $unreadable['unreadable'] = true;
    $check(!$proof::isProvenOffline($unreadable, 60), 'an activity flag that could not be read proves nothing');
    $observed = $proven; $observed['active'] = true;
    $check(!$proof::isProvenOffline($observed, 60), 'observed offline gameplay keeps the account online');

    // The commerce reader agrees with the rule, because it asks it.
    $connection = new class implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
        public array $scenario = ['online' => 0, 'elapsed' => -120, 'activity_flag' => null];
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchOne(string $sql, array $params = []): ?array { $rows = $this->fetchAll($sql, $params); return $rows[0] ?? null; }
        public function fetchAll(string $sql, array $params = []): array {
            if (strpos($sql, 'AS account') !== false) return [['account' => 'Tester', 'blocked' => 0, 'personal_id' => '1234567890123']];
            if (strpos($sql, 'AS online') !== false) return [['online' => $this->scenario['online'], 'disconnected_seconds' => $this->scenario['elapsed']]];
            if (strpos($sql, 'AS activity_flag') !== false) return [['active' => 'Tester', 'activity_flag' => $this->scenario['activity_flag']]];
            return [];
        }
        public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this harness.'); }
        public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this harness.'); }
    };
    $settings = \WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu');
    $settings['game_database'] = 'SyntheticGame';
    $settings['account_database'] = 'SyntheticGame';
    $settings['enabled'] = true;
    $settings['format_verified'] = true;
    $settings['disconnect_grace_seconds'] = 60;
    $settings['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo',
        'table' => 'Character', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character',
        'maximum' => 2000000000, 'active' => true]];
    $settings['offline_activity'] = [[
        'schema' => 'dbo', 'table' => 'OfflineTrade', 'key' => 'AccountID',
        'owner' => 'account', 'active_column' => 'Number',
    ]];
    $adapter = \WebEngine\Backend\Database\Universal\Commerce\AdapterFactory::create($connection, $settings);
    $check($adapter->online()->isAccountOnline('Tester') === true,
        'the commerce reader refuses an account whose evidence does not prove it offline');
});

// ---------------------------------------------------------------------------
// 10. The commerce mode: one policy, in the draft, offered on the SDK page.
// ---------------------------------------------------------------------------
// The platform refuses to infer two approvals: that an item format was
// verified against a stored row, and that an item serial allocator was
// reviewed for concurrency safety. Safe mode requires the evidence. Unsafe
// mode is the owner stating that they accept the risk instead, and it changes
// exactly those two approvals. The mode is a policy of the universal draft,
// so it is recorded there and nowhere else, and the operator chooses it on the
// OmniDragon SDK page.
$phase('commerce-mode-authority', static function () use ($root, $check): void {
    $mode = \WebEngine\Backend\Omniversal\Commerce\CommerceMode::class;
    $check(class_exists($mode), 'the commerce mode is an SDK class');
    $check($mode::resolve([]) === $mode::SAFE, 'a contract that declares no mode is in safe mode');
    $check($mode::isUnsafe(['commerce_mode' => ['mode' => 'unsafe', 'evidence' => '']]), 'a declared unsafe mode is unsafe');

    // The mode belongs to the draft, and the draft validates it.
    $runtimeSource = (string)file_get_contents($root . '/includes/backend/src/Game/AutoDraftRuntime.php');
    $check(strpos($runtimeSource, 'CommerceMode::DRAFT_KEY') !== false, 'the draft carries and validates the commerce mode');
    $check(strpos($runtimeSource, 'setCommerceMode') !== false, 'the draft runtime writes the commerce mode');
    $check(strpos($runtimeSource, 'commerceModes') !== false, 'the draft runtime reports the commerce mode');

    // The candidate and the runtime honour the mode the draft carries.
    $candidateSource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/Commerce/CommerceCandidate.php');
    $check(strpos($candidateSource, 'CommerceMode::isUnsafe') !== false, 'the candidate honours the commerce mode');
    $gatewaySource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/Commerce/CommerceGatewayFactory.php');
    $check(strpos($gatewaySource, 'CommerceMode::apply') !== false, 'the runtime honours the commerce mode');

    // The operator chooses it on the OmniDragon SDK page, and the choice is
    // owner-gated, confirmed and audited.
    $pageSource = (string)file_get_contents($root . '/admincp/inc/omnidragon.php');
    $check(strpos($pageSource, 'admin_omnidragon_commerce_mode_card') !== false, 'the OmniDragon SDK page renders the commerce mode card');
    $moduleSource = (string)file_get_contents($root . '/admincp/modules/backend.php');
    $check(strpos($moduleSource, 'commerce_mode_action') !== false, 'the owner-gated module routes the commerce mode');
    $check(strpos($moduleSource, 'setCommerceMode') !== false, 'the module records the mode through the draft runtime');
    $check(strpos($moduleSource, 'commerce_mode_confirm') !== false, 'the module requires the owner confirmation');
    $check(strpos($moduleSource, 'omniversal.commerce_settings') !== false, 'the module audits the mode and switch change');
    $check(strpos($moduleSource, 'setCommerceToggles') !== false, 'the module records the commerce switches through the draft runtime');
    $check(strpos($moduleSource, 'commerce_enabled') !== false, 'the module reads the commerce enable switch');
    $check(strpos($moduleSource, 'commerce_subsystem_recipes') !== false, 'the module reads the workshop switch');
});

// ---------------------------------------------------------------------------
// 11. One table set, two readers, one answer.
// ---------------------------------------------------------------------------
// The player warehouse page reads a container through the commerce container
// and the OmniDragon Editor reads the same container through the SDK storage
// engine. They are two readers on purpose - the player's reader applies the
// extension entitlement and the vault lock, the administrator's reader shows
// the physical container - but they must never disagree about the bytes, the
// cells or the items. The dedicated fixture proves that on a populated
// synthetic vault; the gate proves that both readers are addressed by one
// contract and that neither is left to a second mapping of its own.
$phase('storage-reader-agreement', static function () use ($root, $check): void {
    $fixture = $root . '/dev/tests/storage-reader-agreement.php';
    $check(is_file($fixture), 'the reader agreement fixture exists');
    $output = [];
    $exit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' 2>&1', $output, $exit);
    $report = trim(implode("\n", $output));
    $check($exit === 0, 'the player and the administrator read the same vault: ' . $report);

    // Both readers are addressed by the one contract, not by a mapping of
    // their own.
    $commerceSource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/Commerce/MssqlStorageContainer.php');
    $check(strpos($commerceSource, 'assertPublishedGeometry') !== false,
        'the commerce reader checks the geometry the authority measured');
    $engineSource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/UniversalStorageEngine.php');
    $check(strpos($engineSource, 'resolveStorageGeometry') !== false,
        'the SDK reader resolves the same measured geometry');
    $check(strpos($engineSource, 'parseContainerBlob') !== false,
        'the SDK reader decodes the container with the SDK codec framework');
});

// ---------------------------------------------------------------------------
// 12. The write path serves the draft, not the profile preset.
// ---------------------------------------------------------------------------
// Commerce never works by itself: the activated universal draft is the only
// authority that configures commerce. That has to hold for the *write* path
// too, because a write is where a configuration mistake costs a player an
// item. The runtime takes its configuration from the activated draft and
// refuses without one, and the Webshop write-path proof - checkout, charge,
// delivery, refusals - runs under that authority.
$phase('commerce-write-authority', static function () use ($root, $check): void {
    $factorySource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/Commerce/CommerceGatewayFactory.php');
    $check(strpos($factorySource, '$runtime->active()') !== false,
        'the commerce runtime reads the activated universal draft');
    $check(strpos($factorySource, 'Legacy Commerce Core settings cannot configure commerce by themselves') !== false,
        'the runtime states that the legacy settings cannot configure commerce by themselves');
    $check(strpos($factorySource, "throw new CommerceNotConfiguredException") !== false,
        'the runtime refuses to configure commerce without an activated draft');

    $writePath = (string)file_get_contents($root . '/dev/tests/webshop-multiwarehouse.php');
    $check(strpos($writePath, 'DraftCommerce::activate(') !== false,
        'the Webshop write-path proof takes its configuration from the activated draft through the shared staging helper');
    $staging = (string)file_get_contents($root . '/dev/tests/Support/DraftCommerce.php');
    $check(strpos($staging, 'CommerceCandidate::fromDraft(') !== false,
        'the shared staging helper binds the reviewed settings to the draft own identifiers');
    $check(strpos($staging, 'CommerceGatewayFactory::settings(') !== false,
        'the shared staging helper takes the configuration back from the runtime');
    $check(stripos($writePath, 'without an activated universal draft the commerce runtime refuses') !== false,
        'the Webshop write-path proof also proves that commerce refuses without a draft');
    $check(strpos($writePath, 'read the vault table the activated draft names') !== false,
        'the Webshop write-path proof proves that the Item Market escrow reads the container the draft names');
    $check(strpos($writePath, 'read the extended vault table the activated draft names') !== false,
        'the Webshop write-path proof proves that the Workshop reads the container the draft names');
    $check(strpos($writePath, 'MarketService::list') !== false || strpos($writePath, '->list(') !== false,
        'the Webshop write-path proof drives the Item Market escrow listing');
    $check(strpos($writePath, '->buy(') !== false,
        'the Webshop write-path proof drives the Item Market escrow purchase');
    $check(strpos($writePath, 'WorkshopService') !== false,
        'the Webshop write-path proof drives the Workshop');
});

// ---------------------------------------------------------------------------
// 13. The player profile, the inventories, the warehouses and the modules.
// ---------------------------------------------------------------------------
// The player profile is where a character, its equipment and its statistics
// meet, and its inventory is decoded by the commerce core service - which is
// the SDK runtime the universal draft configures. The module family is the
// API door to the same containers: the Inventory & Warehouse module reads
// through the SDK storage gateway, and the Commerce module reads through the
// SDK item commerce. One authority, three doors.
$phase('player-profile-and-modules', static function () use ($root, $check): void {
    $profileFixture = $root . '/dev/tests/player-profile-page.php';
    $check(is_file($profileFixture), 'the player profile fixture exists');
    $output = [];
    $exit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($profileFixture) . ' 2>&1', $output, $exit);
    $report = trim(implode("\n", $output));
    $check($exit === 0, 'the player profile page renders the inventory the SDK serves: ' . $report);

    $storageModule = (string)file_get_contents($root . '/includes/backend/src/Modules/StorageModule.php');
    $check(strpos($storageModule, 'omniversalSdk()->playerStorage()') !== false,
        'the Inventory & Warehouse module reads through the SDK storage gateway');
    $check(strpos($storageModule, '/me/characters/{name}/inventory') !== false
        && strpos($storageModule, '/me/characters/{name}/equipment') !== false,
        'the Inventory & Warehouse module serves the character inventory and the equipment');
    $check(strpos($storageModule, "/me/warehouse'") !== false
        && strpos($storageModule, "/me/extended-warehouse'") !== false,
        'the Inventory & Warehouse module serves the warehouse and the extended warehouse');
    $check(strpos($storageModule, 'Nothing here writes game state') !== false,
        'the Inventory & Warehouse module stays read-only');

    $commerceModule = (string)file_get_contents($root . '/includes/backend/src/Modules/CommerceModule.php');
    $check(strpos($commerceModule, 'omniversalSdk()->itemCommerce()') !== false,
        'the Commerce module reads through the SDK item commerce');
    $check(strpos($commerceModule, '/me/market/list') !== false
        && strpos($commerceModule, '/me/market/buy') !== false,
        'the Commerce module serves the market listing and the purchase');

    $kernelSource = (string)file_get_contents($root . '/includes/backend/src/Kernel.php');
    foreach (['SystemModule', 'GameModule', 'StorageModule', 'CommerceModule', 'ContentModule', 'SiteModule'] as $module) {
        $check(strpos($kernelSource, 'new Modules\\' . $module . '()') !== false,
            'the module family composes the ' . $module);
    }
});

// ---------------------------------------------------------------------------
// 14. AutoConfigure prepares the commerce contract, and unsafe mode is allowed.
// ---------------------------------------------------------------------------
// The easy setup is the step that creates the universal draft, so it is also
// the step that decides which mode the draft carries. Safe mode keeps every
// approval required; unsafe mode is the owner accepting the two approvals the
// platform refuses to infer, and the same contract is then prepared.
$phase('autoconfigure-commerce-mode', static function () use ($root, $check): void {
    $fixture = $root . '/dev/tests/autoconfigure-unsafe-mode.php';
    $check(is_file($fixture), 'the AutoConfigure commerce mode fixture exists');
    $output = [];
    $exit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' 2>&1', $output, $exit);
    $report = trim(implode("\n", $output));
    $check($exit === 0, 'AutoConfigure prepares the commerce contract and unsafe mode is allowed: ' . $report);

    // Unsafe mode is what lets the item serial generator run: the allocator is
    // found and read, but its fingerprint is unknown, so the allocation runs
    // without a reviewed contract. It never opens a known mismatch.
    $serialFixture = $root . '/dev/tests/unsafe-mode-serial-allocator.php';
    $check(is_file($serialFixture), 'the unsafe mode serial allocator fixture exists');
    $serialOutput = [];
    $serialExit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($serialFixture) . ' 2>&1', $serialOutput, $serialExit);
    $serialReport = trim(implode("\n", $serialOutput));
    $check($serialExit === 0, 'Unsafe mode allows the item serial generator and never opens a known mismatch: ' . $serialReport);

    $creatorSource = (string)file_get_contents($root . '/includes/backend/src/Game/UniversalDraftCreator.php');
    $check(strpos($creatorSource, 'CommerceMode::DRAFT_KEY') !== false,
        'the easy setup states the commerce mode on the draft it creates');
    $check(strpos($creatorSource, 'CommerceCandidate::fromDraft(') !== false,
        'the easy setup prepares the commerce contract of the draft it creates');
    $check(strpos($creatorSource, 'could not be prepared') !== false,
        'the easy setup reports why a commerce contract could not be prepared');

    // The personal number is text in some deployments and a number in others.
    // A discovery that cannot map it can never publish it, and a draft that
    // cannot publish it can never carry a commerce contract.
    $mapperSource = (string)file_get_contents($root . '/includes/backend/src/Database/Universal/SemanticMapper.php');
    $check(strpos($mapperSource, "'_CLMN_SNONUMBER_'") !== false,
        'the discovery knows the personal number column');
});

// ---------------------------------------------------------------------------
// 15. Every guarded commerce form answers the guard.
// ---------------------------------------------------------------------------
// The commerce mutation guard refuses a submission that does not carry the
// completeness marker, and it says so with "The form is incomplete. Reload
// this page before submitting." That sentence is a poor way to learn that a
// button was never wired to its form: the operator sees a broken button and no
// clue. The guard is right to ask - it proves the form was rendered in full
// before it was submitted - so the forms have to answer it.
$phase('guarded-commerce-forms', static function () use ($root, $check): void {
    $fixture = $root . '/dev/tests/commerce-form-guard.php';
    $check(is_file($fixture), 'the guarded commerce form fixture exists');
    $output = [];
    $exit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' 2>&1', $output, $exit);
    $report = trim(implode("\n", $output));
    $check($exit === 0, 'every guarded commerce form carries the marker the guard asks for: ' . $report);

    // The diagnostics button and the draft commerce buttons are the two that
    // an operator reaches for first.
    $backendSource = (string)file_get_contents($root . '/admincp/modules/backend.php');
    $check(strpos($backendSource, 'commerce_diagnose') !== false && strpos($backendSource, 'commerce_complete') !== false,
        'the commerce diagnostics form carries the marker');
    $draftSource = (string)file_get_contents($root . '/admincp/inc/autodraft.php');
    $check(strpos($draftSource, 'commerce_prepare') !== false && strpos($draftSource, 'commerce_complete') !== false,
        'the universal draft form carries the marker');
});

// ---------------------------------------------------------------------------
// 16. Production audit: no production code resolves a legacy class.
// ---------------------------------------------------------------------------
// The legacy package may keep its compatibility aliases, and the declared
// bridge may keep naming the historical names in strings, but no production
// file may reach for a legacy class in code.
$phase('production-audit', static function () use ($root, $symbolsOf, $check, &$declaredLegacySites): void {
    $roots = [
        'includes/backend', 'includes/classes', 'modules', 'admincp',
        'templates', 'install', 'native', 'dev/tools',
    ];
    $violations = [];
    $declared = [];
    foreach ($roots as $relative) {
        $directory = $root . '/' . $relative;
        if (!is_dir($directory)) continue;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
            $path = str_replace('\\', '/', $file->getPathname());
            $source = (string)file_get_contents($path);
            // Only the legacy namespace itself is interesting. A canonical class
            // whose own name contains "CommerceCore" is not a legacy reference.
            if (preg_match('/ZendaMod\\\\+CommerceCore/', $source) !== 1) continue;
            $legacyClasses = [];
            foreach ($symbolsOf($path) as $symbol => $fallback) {
                if (strpos((string)$symbol, 'ZendaMod\\CommerceCore\\') === 0) $legacyClasses[] = $symbol;
            }
            $short = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
            if ($legacyClasses !== []) {
                $violations[$short] = array_values(array_unique($legacyClasses));
                continue;
            }
            // The historical name survives only as a string: a documented
            // compatibility site, reported so it stays visible.
            $declared[] = $short;
        }
    }
    $declaredLegacySites = $declared;
    foreach ($violations as $file => $symbols) {
        $check(false, 'production code resolves a legacy class: ' . $file . ' -> ' . implode(', ', $symbols));
    }
    $check($violations === [],
        'no production file resolves a legacy Commerce Core class (' . count($declared) . ' documented string-only compatibility sites remain)');
});

// ---------------------------------------------------------------------------
// 17. Independence: the legacy package was never needed.
// ---------------------------------------------------------------------------
$phase('independence', static function () use ($check): void {
    $check($GLOBALS['legacyRequests'] === [],
        'no legacy Commerce Core class was requested (' . implode(', ', $GLOBALS['legacyRequests']) . ')');
    $legacyFiles = [];
    foreach (get_included_files() as $file) {
        if (strpos(str_replace('\\', '/', $file), '/includes/commerce-core/') !== false) {
            $legacyFiles[] = $file;
        }
    }
    $check($legacyFiles === [], 'no legacy Commerce Core file was loaded (' . implode(', ', $legacyFiles) . ')');
});

// ---------------------------------------------------------------------------
// 18. Report.
// ---------------------------------------------------------------------------
// The owned temporary configuration is removed again: the harness leaves no
// file behind in the workspace or in the temporary directory.
if ($authorityDirectory !== null && is_dir($authorityDirectory)) {
    foreach (glob($authorityDirectory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($authorityDirectory);
}
// The house convention is one PASS line on stdout and the evidence beside it.
// The report goes to stderr so a runner that prints the last stdout line
// still shows the verdict, and so a runner that prints everything shows both.
$report = [];
$report[] = 'Omniversal SDK surface compatibility harness';
$report[] = '--------------------------------------------------------------';
foreach ($surfaces as $surface) {
    $report[] = '  surface : ' . $surface['label'];
}
$report[] = '  runtime : legacy Commerce Core autoload REFUSED';
$report[] = '--------------------------------------------------------------';
if ($failures === []) {
    $report[] = '  audit   : no production file resolves a legacy Commerce Core class';
    $report[] = '  declared string-only legacy compatibility sites (no class is resolved by them):';
    foreach ($declaredLegacySites as $site) {
        $report[] = '    - ' . $site;
    }
    fwrite(STDERR, implode(PHP_EOL, $report) . PHP_EOL);
    echo 'PASS: ' . $checks . ' compatibility checks across Webshop, Player Item Market, Workshop and the'
        . ' OmniDragon (Zenda) Editor warehouse & inventory. Synthetic services only; no installed bootstrap,'
        . ' SQL, HTTP or activation.' . PHP_EOL;
    exit(0);
}
$report[] = '  FAILURES:';
foreach ($failures as $failure) {
    $report[] = '    - ' . $failure;
}
fwrite(STDERR, implode(PHP_EOL, $report) . PHP_EOL);
exit(1);

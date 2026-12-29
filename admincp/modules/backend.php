<?php
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
if(!isLoggedIn() || !canAccessAdminCP($_SESSION['username'])) { http_response_code(403); exit; }
require_once __DIR__.'/../inc/actions.php';
require_once __DIR__.'/../inc/configuration.php';
require_once __DIR__.'/../inc/server-mode.php';
require_once __DIR__.'/../inc/autodraft.php';
require_once __DIR__.'/../inc/omnidragon.php';
require_once __DIR__.'/../inc/backend-api.php';

$databaseSchema = [
    'SQL_DB_HOST' => ['label' => 'MSSQL host', 'max' => 253, 'description' => 'Hostname, IP address or named SQL Server instance. For ODBC, an optional comma and TCP port can be included in the host.'],
    'SQL_DB_PORT' => ['type' => 'int', 'label' => 'TCP port', 'min' => 1, 'max' => 65535, 'description' => 'SQLSRV and DBLIB TCP port, usually 1433. ODBC uses its host or configured server instance.'],
    'SQL_DB_NAME' => ['label' => '1. Game database (Required)', 'max' => 128, 'description' => 'Database containing game accounts and characters, usually MuOnline.'],
    'SQL_USE_2_DB' => ['type' => 'bool', 'label' => 'Separate account database', 'description' => 'Enable when accounts are stored in a second database such as Me_MuOnline.'],
    'SQL_DB_2_NAME' => ['label' => '2. Account database (Optional)', 'max' => 128, 'required' => false, 'description' => 'Required only when separate account database is enabled. The game database is used otherwise.'],
    'SQL_USE_3_DB' => ['type' => 'bool', 'label' => 'Exclusive ZendaWeb database', 'description' => 'Enable when website tables, news, logs, and credits are stored in an exclusive ZendaWeb database.'],
    'SQL_DB_3_NAME' => ['label' => '3. ZendaWeb database (Exclusive)', 'max' => 128, 'required' => false, 'description' => 'Required only when exclusive ZendaWeb database is enabled. The account or game database is used otherwise.'],
    'SQL_DB_USER' => ['label' => 'Database login', 'max' => 128, 'description' => 'SQL Server login used by the website.'],
    'SQL_DB_PASS' => ['type' => 'secret', 'label' => 'Database password', 'max' => 1024, 'description' => 'Leave blank to keep the current password. Enter a replacement to update it.'],
    'SQL_PDO_DRIVER' => ['type' => 'choice', 'label' => 'PHP database driver', 'allow_saved' => false, 'choices' => ['3' => 'ODBC — SQL Server', '2' => 'SQLSRV — Microsoft driver', '1' => 'DBLIB — FreeTDS'], 'description' => 'Choose a driver available in your PHP installation. The connection check confirms it works.'],
    'SQL_PASSWORD_ENCRYPTION' => ['type' => 'choice', 'label' => 'Game password format', 'allow_saved' => false, 'choices' => ['none' => 'Plaintext — server type 0', 'wzmd5' => 'Webzen MD5 — server type 1', 'phpmd5' => 'PHP MD5 — server type 2', 'sha256' => 'IGCN SHA256 — server type 3'], 'description' => 'Match the DataServer password configuration and column type. Saving this setting does not convert existing passwords. Legacy SQL_ENABLE_MD5 settings are used until a format is explicitly saved.'],
    'SQL_SHA256_SALT' => ['type' => 'secret', 'label' => 'SHA256 game salt', 'max' => 1024, 'description' => 'Required for SHA256 and must match PasswordEncryptSalt in the DataServer. Leave blank to preserve it. The value remains hidden; WEBENGINE_SQL_SHA256_SALT can provide it outside the public directory.'],
];

$serverModeCheck = null;
$serverModeDetection = null;
$serverModeSelected = null;
$autodraftOutcome = null;

if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        admincp_require_post();
        if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??'')))throw new DomainException('Only the website owner can change SDK control-center settings.');
        if(isset($_POST['sdk_inspect'])) {
            if($_POST['sdk_inspect']!=='compatibility')throw new DomainException('Invalid SDK inspection.');
        } elseif(isset($_POST['commerce_mode_action'])) {
            // The commerce mode and the commerce switches belong to the draft,
            // because the draft is the only authority that configures commerce
            // and the only place the owner can reach it. One submission
            // records both, so the owner does not have to make two decisions
            // in two places.
            \WebEngine\Backend\Commerce\Security\Guard::mutation((array)config('admins',true),(array)($_SESSION??[]),(array)($_SERVER??[]),$_POST);
            $revision=admincfg_text($_POST['revision']??null,'Configuration revision',128);
            $mode=admincfg_choice($_POST['commerce_mode']??null,'Commerce mode',[\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE,\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE]);
            $evidence=admincfg_text($_POST['commerce_mode_evidence']??'','Commerce mode statement',2000,false);
            if(empty($_POST['commerce_mode_confirm']))throw new DomainException('Confirm the commerce mode and switches before they are applied.');
            if($mode===\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE&&$evidence==='')throw new DomainException('State why unsafe mode is accepted before applying it.');
            $enabled=!empty($_POST['commerce_enabled']);
            $subsystems=[
                'storage'=>!empty($_POST['commerce_subsystem_storage']),
                'economy'=>!empty($_POST['commerce_subsystem_storage']),
                'recipes'=>!empty($_POST['commerce_subsystem_recipes']),
            ];
            $runtime=backend()->autoDraft();
            $runtime->setCommerceMode($mode,$evidence,$revision);
            $runtime->setCommerceToggles($enabled,$subsystems,$revision);
            if(method_exists(backend(),'logger'))backend()->logger()->audit('omniversal.commerce_settings',(string)($_SESSION['username']??''),'game_autodraft');
            $_SESSION['backend_notice']='Commerce mode set to '.$mode.'. '.($enabled?'Commerce is enabled.':'Commerce stays closed.').' Storage '.($subsystems['storage']?'on':'off').', recipes '.($subsystems['recipes']?'on':'off').'.'
                .($mode===\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE?' Unsafe mode lets the item serial generator run without a reviewed allocator contract; every other check still applies.':'');
            header('Location: '.__PATH_ADMINCP_HOME__.'?module='.(($admincpModule??'backend')==='connection_settings'?'connection_settings':'backend').'&tab=omniversal',true,303);
            exit;
        } elseif(isset($_POST['settings_submit'])) {
            $current = method_exists(backend(), 'config') ? backend()->config()->legacy() : [];
            $current['SQL_PASSWORD_ENCRYPTION'] = $current['SQL_PASSWORD_ENCRYPTION'] ?? (!empty($current['SQL_ENABLE_MD5']) ? 'wzmd5' : 'none');
            $databaseChoices = admincfg_database_choices();
            $databaseFields = [];
            foreach(['SQL_DB_NAME', 'SQL_DB_2_NAME', 'SQL_DB_3_NAME'] as $key) {
                $databaseFields[$key] = $databaseChoices;
                if(!array_key_exists((string)($current[$key] ?? ''), $databaseFields[$key])) {
                    $databaseFields[$key][(string)($current[$key] ?? '')] = 'Current database — ' . (string)($current[$key] ?? '');
                }
                $databaseFields[$key]['__custom__'] = 'Custom database name';
            }
            $input = $_POST;
            foreach($databaseFields as $key => $choices) {
                $selected = admincfg_choice($input[$key] ?? null, 'database selection', array_keys($choices));
                $input[$key] = $selected === '__custom__' ? ($input[$key.'_custom'] ?? null) : $selected;
            }
            foreach(['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT'] as $key) {
                if(getenv('WEBENGINE_'.$key) !== false) $input[$key] = (string)($current[$key] ?? '');
            }
            $values = admincfg_validate($databaseSchema, $input, $current);
            \WebEngine\Backend\Game\PasswordCodec::fromConfig($values);
            if($values['SQL_USE_2_DB'] && $values['SQL_DB_2_NAME'] === '') throw new DomainException('Enter the separate account database name.');
            if(!empty($values['SQL_USE_3_DB']) && empty($values['SQL_DB_3_NAME'])) throw new DomainException('Enter the exclusive ZendaWeb database name.');
            foreach(['SQL_DB_HOST','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME'] as $key) {
                if(!empty($values[$key]) && preg_match('/[;{}\\x00-\\x1f\\x7f]/', $values[$key])) throw new DomainException('Database host and names cannot contain connection-string separators.');
            }
            $checkDatabases = [$values['SQL_DB_NAME']];
            if($values['SQL_USE_2_DB'] && $values['SQL_DB_2_NAME'] !== '') $checkDatabases[] = $values['SQL_DB_2_NAME'];
            if(!empty($values['SQL_USE_3_DB']) && !empty($values['SQL_DB_3_NAME'])) $checkDatabases[] = $values['SQL_DB_3_NAME'];
            foreach(array_unique(array_filter($checkDatabases)) as $database) {
                if(class_exists('dB')) {
                    $connection = new dB($values['SQL_DB_HOST'], $values['SQL_DB_PORT'], $database, $values['SQL_DB_USER'], $values['SQL_DB_PASS'], $values['SQL_PDO_DRIVER']);
                    if($connection->dead) throw new DomainException('The database connection check failed for "'.$database.'". Confirm the host, database, credentials and installed driver. Existing settings were preserved.');
                }
            }
            if(method_exists(backend(), 'config')) {
                backend()->config()->patchLegacy($values);
            }
            if(method_exists(backend(), 'universal')) {
                try {
                    backend()->universal()->cache()->invalidate();
                    backend()->universal()->sync();
                } catch(Throwable $ignored) {}
            }
            if(method_exists(backend(), 'logger')) {
                backend()->logger()->audit('backend.database', $_SESSION['username'], 'backend');
            }
            $_SESSION['backend_notice'] = 'Connection checks passed and database settings saved.';
            $targetModule = ($admincpModule ?? 'backend') === 'connection_settings' ? 'connection_settings' : 'backend';
            header('Location: ' . __PATH_ADMINCP_HOME__ . '?module=' . $targetModule . '&tab=database', true, 303);
            exit;
        } elseif(isset($_POST['autodraft_action'])) {
            $autodraftOutcome = admin_autodraft_submit($_POST);
        } elseif(isset($_POST['server_mode_action']) && $_POST['server_mode_action'] === 'sync_universal_cache') {
            $actor = (string)($_SESSION['username'] ?? '');
            if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), $actor)) {
                throw new DomainException('Only the website owner can re-scan and synchronize universal database cache.');
            }
            $universalManager = method_exists(backend(), 'universal')
                ? backend()->universal()
                : new \WebEngine\Backend\Database\Universal\UniversalDatabaseManager(backend()->connections(), backend()->config(), backend()->config()->cacheFile('universal-schema.cache.json'));
            $syncReport = $universalManager->sync();
            $universalManager->exportRuntimeConstants($syncReport['mapping'] ?? null, true);
            if(method_exists(backend(), 'logger')) {
                backend()->logger()->audit('universal_database.sync_cache', $actor, (string)($syncReport['fingerprint'] ?? 'manual'));
            }
            $_SESSION['backend_notice'] = 'Universal schema cache re-scanned and synchronized. Discovered constants and capabilities updated.';
            header('Location: ' . __PATH_ADMINCP_HOME__ . '?module=backend&tab=compatibility', true, 303);
            exit;
        } elseif(isset($_POST['server_mode_action'])) {
            $serverModeOutcome = admin_server_mode_submit($_POST);
            $serverModeSelected = $serverModeOutcome['id'];
            if(isset($serverModeOutcome['check'])) {
                $serverModeCheck = $serverModeOutcome['check'];
            } elseif(isset($serverModeOutcome['detection'])) {
                $serverModeDetection = $serverModeOutcome['detection'];
            } else {
                $_SESSION['backend_notice'] = $serverModeOutcome['notice'];
                header('Location: ' . __PATH_ADMINCP_HOME__ . '?module=backend&mode=' . rawurlencode($serverModeSelected) . '#server-mode', true, 303);
                exit;
            }
        } elseif(isset($_POST['save_backend_settings'])) {
            $enabled = admincfg_bool($_POST['api_enabled'] ?? null, 'API status');
            $bytes = admincfg_integer($_POST['api_max_body'] ?? null, 'Maximum API request size', 1024, 10485760);
            $rate = admincfg_integer($_POST['api_requests'] ?? null, 'API requests per minute', 1, 100000);
            $shared = admincfg_bool($_POST['database_shared'] ?? null, 'Shared connections');
            $text = admincfg_text($_POST['trusted_proxies'] ?? '', 'Trusted proxy addresses', 4000, false);
            $proxies = [];
            foreach(preg_split('/\R/u', $text) ?: [] as $ip) {
                $ip = trim($ip);
                if($ip === '') continue;
                if(!filter_var($ip, FILTER_VALIDATE_IP)) throw new DomainException('Enter one valid proxy IP address per line.');
                $proxies[] = $ip;
            }
            if(count($proxies) > 100) throw new DomainException('Configure up to 100 trusted proxies.');
            $revision = admincfg_text($_POST['api_policy_revision'] ?? '', 'API policy revision', 64, true);
            backend()->bootApi();
            backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT', '/admin/api-policy', [
                'enabled'=>$enabled, 'max_body_bytes'=>$bytes, 'requests_per_minute'=>$rate,
                'shared_connections'=>$shared, 'trusted_proxies'=>array_values(array_unique($proxies)),
                'revision'=>$revision, 'csrf_token'=>$_POST['csrf_token'] ?? null,
            ], [], [], (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown')));
            $_SESSION['backend_notice'] = 'OmniDragon API policy saved. Changes apply on the next request.';
            $targetModule = ($admincpModule ?? 'backend') === 'connection_settings' ? 'connection_settings' : 'backend';
            header('Location: ' . __PATH_ADMINCP_HOME__ . '?module=' . $targetModule . '&tab=api', true, 303);
            exit;
        } else {
            if(!is_string($_POST['id'] ?? null) || !is_string($_POST['scope'] ?? null) || !in_array($_POST['enabled'] ?? null, ['0','1'], true)) {
                throw new DomainException('Invalid module request.');
            }
            if($_POST['scope'] === 'backend') {
                throw new DomainException('Registered backend modules are always active and cannot be disabled.');
            } elseif($_POST['scope'] === 'website') {
                throw new DomainException('Website features are always active and cannot be disabled. Every feature owns its own configuration flag.');
            } else {
                throw new DomainException('Invalid module scope.');
            }
        }
        if(!isset($_POST['server_mode_action']) && !isset($_POST['autodraft_action']) && !isset($_POST['sdk_inspect'])) {
            header('Location: ' . __PATH_ADMINCP_HOME__ . '?module=backend', true, 303);
            exit;
        }
    } catch(Throwable $e) {
        if(isset($_POST['server_mode_action']) && (!($e instanceof DomainException) || $e->getPrevious())) {
            $reference = bin2hex(random_bytes(8));
            try { if(method_exists(backend(), 'logger')) backend()->logger()->error($reference, $e); } catch(Throwable $ignored) {}
            $safeError = $e instanceof DomainException ? htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') : 'Server Mode could not complete this request. Review the profile status and try again.';
            message('error', $safeError.' Reference: '.$reference);
        } else {
            message('error', htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }
}

$backendEscape = static function($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };

// Database configuration state
$dbDefaults = [
    'SQL_DB_HOST' => 'localhost', 'SQL_DB_PORT' => '1433', 'SQL_DB_NAME' => 'MuOnline',
    'SQL_USE_2_DB' => false, 'SQL_DB_2_NAME' => '',
    'SQL_USE_3_DB' => false, 'SQL_DB_3_NAME' => 'ZendaWeb',
    'SQL_DB_USER' => 'sa', 'SQL_DB_PASS' => '',
    'SQL_PDO_DRIVER' => '3', 'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_SHA256_SALT' => ''
];
$dbCurrent = method_exists(backend(), 'config') ? backend()->config()->legacy() : [];
$dbCurrent = array_replace($dbDefaults, $dbCurrent);
$dbCurrent['SQL_PASSWORD_ENCRYPTION'] = $dbCurrent['SQL_PASSWORD_ENCRYPTION'] ?? (!empty($dbCurrent['SQL_ENABLE_MD5']) ? 'wzmd5' : 'none');

$databaseChoices = [];
// Database discovery is explicit, never a side effect of opening the SDK overview.
if(($_GET['tab']??'')==='database' || ($admincpModule??'')==='connection_settings')$databaseChoices=admincfg_database_choices();
$databaseFields = [];
foreach(['SQL_DB_NAME', 'SQL_DB_2_NAME', 'SQL_DB_3_NAME'] as $key) {
    $databaseFields[$key] = $databaseChoices;
    if(!array_key_exists((string)($dbCurrent[$key] ?? ''), $databaseFields[$key])) {
        $databaseFields[$key][(string)($dbCurrent[$key] ?? '')] = 'Current database — ' . (string)($dbCurrent[$key] ?? '');
    }
    $databaseFields[$key]['__custom__'] = 'Custom database name';
}

// API and backend gateway state
$backendSettings = method_exists(backend(), 'settings') ? backend()->settings() : [
    'api' => ['enabled' => true, 'max_body_bytes' => 1048576, 'requests_per_minute' => 120],
    'database' => ['shared_connections' => false],
    'security' => ['trusted_proxies' => []]
];

// Determine active tab
$moduleRoute = ($admincpModule ?? '') === 'connection_settings' ? 'connection_settings' : 'backend';
$backendBaseUrl = function_exists('admincp_base') ? admincp_base($moduleRoute) : '?module='.$moduleRoute;
$activeTab = $_GET['tab'] ?? ($moduleRoute === 'connection_settings' ? 'database' : 'omniversal');
if (isset($_POST['autodraft_action'])) $activeTab = ($_POST['autodraft_action'] ?? '') === 'commerce_diagnose' ? 'compatibility' : 'server-mode';
if(isset($_POST['sdk_inspect']))$activeTab='compatibility';
if(isset($_POST['settings_submit']))$activeTab='database';
if(isset($_POST['save_backend_settings']))$activeTab='api';
if(isset($_GET['mode']) || (isset($_POST['server_mode_action']) && $_POST['server_mode_action'] !== 'sync_universal_cache')) {
    $activeTab = 'server-mode';
}
if(!is_string($activeTab) || !array_key_exists($activeTab,admin_backend_api_navigation())) {
    $activeTab = $moduleRoute === 'connection_settings' ? 'database' : 'omniversal';
}
$omniSnapshot=admin_omnidragon_snapshot(backend());

echo '<div class="admin-backend-workspace">';

// Header
echo '<div class="admin-backend-header">';
echo '<div>';
echo '<h1 class="page-header admin-backend-header-title">'.($moduleRoute === 'connection_settings' ? 'Connection settings' : 'OmniDragon Control Center').'</h1>';
echo '<p class="admin-backend-header-desc">Omniversal SDK &mdash; data &amp; mappings. OmniDragon Control Center &mdash; administration. OmniDragon API &mdash; unified APIs. OmniDragon Family &mdash; family members.</p>';
echo '</div>';
echo '<div class="admin-backend-header-actions">';
echo '<a href="'.__BASE_URL__.'api/v1/health" target="_blank" rel="noopener" class="btn btn-sm btn-outline-info"><i class="fas fa-heartbeat mr-1" aria-hidden="true"></i> API Health</a>';
echo '<a href="'.__BASE_URL__.'api/v1/openapi" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="fas fa-book mr-1" aria-hidden="true"></i> OpenAPI Docs</a>';
echo '</div>';
echo '</div>';

if(isset($_SESSION['backend_notice'])) {
    message('success', $backendEscape($_SESSION['backend_notice']));
    unset($_SESSION['backend_notice']);
}

// Top Status & Overview Strip
$activeProfile = function_exists('config') ? (config('server_files', true) ?? 'default') : 'default';
$driverNames = ['1' => 'DBLIB (FreeTDS)', '2' => 'SQLSRV (Microsoft)', '3' => 'ODBC (SQL Server)'];
$driverLabel = $driverNames[(string)($dbCurrent['SQL_PDO_DRIVER'] ?? '3')] ?? 'ODBC';
$proxyCount = count($backendSettings['security']['trusted_proxies'] ?? []);

echo '<details class="admin-backend-overview"><summary><span><i class="fas fa-sliders-h" aria-hidden="true"></i> System summary</span><span class="admin-backend-overview-state">API '.(!empty($backendSettings['api']['enabled']) ? 'enabled' : 'disabled').' &middot; '.$backendEscape($activeProfile).'</span></summary><div class="admin-backend-status-strip">';
// Card 1: Database
echo '<div class="admin-backend-status-card status-db">';
echo '<span class="admin-backend-kicker">Database Connection</span>';
echo '<div class="admin-backend-val"><span>'.$backendEscape($dbCurrent['SQL_DB_HOST'] ?? 'localhost').':'.$backendEscape($dbCurrent['SQL_DB_PORT'] ?? '1433').'</span><span class="admin-backend-badge is-ok">MSSQL</span></div>';
$dbSummary = 'Game: <strong>'.$backendEscape($dbCurrent['SQL_DB_NAME'] ?? 'MuOnline').'</strong>';
if(!empty($dbCurrent['SQL_USE_2_DB'])) {
    $dbSummary .= ' &middot; Account: <strong>'.$backendEscape($dbCurrent['SQL_DB_2_NAME'] ?? '').'</strong>';
}
if(!empty($dbCurrent['SQL_USE_3_DB'])) {
    $dbSummary .= ' &middot; ZendaWeb: <strong>'.$backendEscape($dbCurrent['SQL_DB_3_NAME'] ?? '').'</strong>';
}
$dbSummary .= ' &middot; Driver: '.$backendEscape($driverLabel);
echo '<div class="admin-backend-sub">'.$dbSummary.'</div>';
echo '</div>';

// Card 2: API
echo '<div class="admin-backend-status-card status-api">';
echo '<span class="admin-backend-kicker">API &amp; Gateway</span>';
echo '<div class="admin-backend-val"><span>'.($backendSettings['api']['enabled'] ? 'Active Gateway' : 'Gateway Inactive').'</span>'.($backendSettings['api']['enabled'] ? '<span class="admin-backend-badge is-ok">Enabled</span>' : '<span class="admin-backend-badge is-warn">Disabled</span>').'</div>';
echo '<div class="admin-backend-sub">Limit: '.(int)round(($backendSettings['api']['max_body_bytes'] ?? 1048576) / 1024).' KB &middot; '.(int)($backendSettings['api']['requests_per_minute'] ?? 120).' req/min</div>';
echo '</div>';

// Card 3: Server Mode
echo '<div class="admin-backend-status-card status-mode">';
echo '<span class="admin-backend-kicker">Game Server Mode</span>';
echo '<div class="admin-backend-val"><span>'.$backendEscape($activeProfile).'</span><span class="admin-backend-badge is-info">Profile</span></div>';
echo '<div class="admin-backend-sub">Active game table and column mapping adapter</div>';
echo '</div>';

// Card 4: Connection Policy
echo '<div class="admin-backend-status-card status-sec">';
echo '<span class="admin-backend-kicker">Connection Policy</span>';
echo '<div class="admin-backend-val"><span>'.($backendSettings['database']['shared_connections'] ? 'Shared' : 'Isolated').'</span>'.($backendSettings['database']['shared_connections'] ? '<span class="admin-backend-badge is-info">Shared</span>' : '<span class="admin-backend-badge is-ok">Isolated</span>').'</div>';
echo '<div class="admin-backend-sub">Proxies: '.$proxyCount.' configured trusted IP'.($proxyCount === 1 ? '' : 's').'</div>';
echo '</div>';
echo '</div>';

echo '</details>';

// Modular Navigation Tab Bar
echo '<nav class="admin-backend-nav-tabs" role="tablist" aria-label="Backend Sections">';
foreach(admin_backend_api_navigation() as $tabKey=>[$tabGroup,$tabLabel,$tabIcon]) {
    echo '<a href="'.$backendEscape($backendBaseUrl.'&tab='.$tabKey).'" class="admin-backend-tab-btn'.($activeTab===$tabKey?' is-active':'').'" data-tab-key="'.$tabKey.'" data-tab-target="pane-'.$tabKey.'" role="tab" aria-selected="'.($activeTab===$tabKey?'true':'false').'"><i class="fas fa-'.$tabIcon.' admin-backend-tab-icon" aria-hidden="true"></i><span><small>'.$tabGroup.'</small> '.$tabLabel.'</span></a>';
}
echo '</nav>';

// Tab Content Panes
echo '<div class="admin-backend-tab-content">';
echo '<div id="pane-omniversal" class="admin-backend-pane'.($activeTab==='omniversal'?' is-active':'').'" role="tabpanel">';
admin_backend_api_omniversal($backendBaseUrl);
echo '</div>';
echo '<div id="pane-overview" class="admin-backend-pane'.($activeTab==='overview'?' is-active':'').'" role="tabpanel">';
admin_omnidragon_render($omniSnapshot,$backendBaseUrl);
echo '</div>';

// ==========================================
// Pane 1: Database Connection
// ==========================================
echo '<div id="pane-database" class="admin-backend-pane'.($activeTab==='database'?' is-active':'').'" role="tabpanel">';
echo '<section class="admin-backend-card">';
echo '<div class="admin-backend-card-header">';
echo '<h3><i class="fas fa-database text-info mr-2" aria-hidden="true"></i> MSSQL Database Connection Settings</h3>';
echo '<p>Configure the MSSQL database connections used by the game server and website. Connections are checked before saving. Passwords and encryption salts remain hidden; leaving them blank preserves current values.</p>';
echo '</div>';

echo '<form method="post" action="'.$backendBaseUrl.'&amp;tab=database" class="admin-backend-db-form">'.csrf_field();

echo '<div class="admin-backend-form-section">';
echo '<div class="admin-backend-form-section-title"><i class="fas fa-network-wired mr-1" aria-hidden="true"></i> Server &amp; PHP Driver</div>';
echo '<div class="admin-config-grid">';
echo admincfg_render_fields(['SQL_DB_HOST' => $databaseSchema['SQL_DB_HOST'], 'SQL_DB_PORT' => $databaseSchema['SQL_DB_PORT'], 'SQL_PDO_DRIVER' => $databaseSchema['SQL_PDO_DRIVER']], $dbCurrent);
echo '</div></div>';

echo '<div class="admin-backend-form-section">';
echo '<div class="admin-backend-form-section-title"><i class="fas fa-table mr-1" aria-hidden="true"></i> Game, Account &amp; ZendaWeb Databases</div>';
echo '<div class="admin-config-grid">';
echo '<div>'.admincfg_field('SQL_DB_NAME', $databaseSchema['SQL_DB_NAME']['label'], $databaseSchema['SQL_DB_NAME']['description'].' Available databases come from a read-only query on the current SQL Server.', admincfg_select('SQL_DB_NAME', $databaseFields['SQL_DB_NAME'], $dbCurrent['SQL_DB_NAME'] ?? '', false));
echo admincfg_field('SQL_DB_NAME_custom', 'Custom database name', 'Used only when Custom database name is selected. Choose this when deploying to another SQL Server.', admincfg_input('SQL_DB_NAME_custom', '', 'text', ['maxlength' => 128])).'</div>';
echo admincfg_render_fields(['SQL_USE_2_DB' => $databaseSchema['SQL_USE_2_DB']], $dbCurrent);
echo '<div>'.admincfg_field('SQL_DB_2_NAME', $databaseSchema['SQL_DB_2_NAME']['label'], $databaseSchema['SQL_DB_2_NAME']['description'].' Available databases come from a read-only query on the current SQL Server.', admincfg_select('SQL_DB_2_NAME', $databaseFields['SQL_DB_2_NAME'], $dbCurrent['SQL_DB_2_NAME'] ?? '', false));
echo admincfg_field('SQL_DB_2_NAME_custom', 'Custom database name', 'Used only when Custom database name is selected.', admincfg_input('SQL_DB_2_NAME_custom', '', 'text', ['maxlength' => 128])).'</div>';
echo admincfg_render_fields(['SQL_USE_3_DB' => $databaseSchema['SQL_USE_3_DB']], $dbCurrent);
echo '<div>'.admincfg_field('SQL_DB_3_NAME', $databaseSchema['SQL_DB_3_NAME']['label'], $databaseSchema['SQL_DB_3_NAME']['description'].' Available databases come from a read-only query on the current SQL Server.', admincfg_select('SQL_DB_3_NAME', $databaseFields['SQL_DB_3_NAME'], $dbCurrent['SQL_DB_3_NAME'] ?? '', false));
echo admincfg_field('SQL_DB_3_NAME_custom', 'Custom database name', 'Used only when Custom database name is selected.', admincfg_input('SQL_DB_3_NAME_custom', '', 'text', ['maxlength' => 128])).'</div>';
echo '</div></div>';

echo '<div class="admin-backend-form-section">';
echo '<div class="admin-backend-form-section-title"><i class="fas fa-key mr-1" aria-hidden="true"></i> Authentication &amp; Password Formats</div>';
echo '<div class="admin-config-grid">';
echo admincfg_render_fields([
    'SQL_DB_USER' => $databaseSchema['SQL_DB_USER'],
    'SQL_DB_PASS' => $databaseSchema['SQL_DB_PASS'],
    'SQL_PASSWORD_ENCRYPTION' => $databaseSchema['SQL_PASSWORD_ENCRYPTION'],
    'SQL_SHA256_SALT' => $databaseSchema['SQL_SHA256_SALT']
], $dbCurrent);
echo '</div></div>';

echo '<p class="setting-description mt-3">WEBENGINE_SQL_* environment variables take priority and are preserved when this form is saved.</p>';
echo '<div class="admin-backend-actions-bar">';
echo '<button class="btn btn-primary" type="submit" name="settings_submit" value="1"><i class="fas fa-check-circle mr-1" aria-hidden="true"></i> Check connection and save</button>';
echo '</div>';
echo '</form></section></div>';

// ==========================================
// Pane 2: API & Gateway
// ==========================================
echo '<div id="pane-api" class="admin-backend-pane'.($activeTab==='api'?' is-active':'').'" role="tabpanel">';
echo '<section class="admin-backend-card">';
echo '<div class="admin-backend-card-header">';
echo '<h3><i class="fas fa-network-wired text-success mr-2" aria-hidden="true"></i> API gateway</h3>';
echo '<p>Control API availability and traffic limits. Changes apply when you save.</p>';
echo '</div>';

// Revision and displayed policy must originate from one SDK snapshot, not separate file reads.
$apiPolicySnapshot = null;
if(method_exists(backend(), 'omniversalSdk')) {
    $policySdk = backend()->omniversalSdk();
    if($policySdk instanceof \WebEngine\Backend\Omniversal\OmniversalSdkInterface) {
        $apiPolicySnapshot = $policySdk->apiPolicy()->snapshot();
        foreach(['api','database','security'] as $section)$backendSettings[$section] = array_replace($backendSettings[$section] ?? [], $apiPolicySnapshot[$section]);
    }
}
echo '<form method="post" action="'.$backendBaseUrl.'&amp;tab=api">'.csrf_field().'<input type="hidden" name="api_policy_revision" value="'.$backendEscape($apiPolicySnapshot['revision'] ?? '').'"><div class="admin-config-grid">';
echo admincfg_field('api_enabled', 'API status', 'Control the versioned API. The website AdminCP remains available.', admincfg_select('api_enabled', ['1' => 'Enabled', '0' => 'Disabled'], ($backendSettings['api']['enabled'] ?? true) ? '1' : '0', false));
echo admincfg_field('api_max_body', 'Maximum request size', 'Limit the size of API request bodies.', admincfg_select('api_max_body', ['262144' => '256 KB', '1048576' => '1 MB (default)', '2097152' => '2 MB', '8388608' => '8 MB'], $backendSettings['api']['max_body_bytes'] ?? 1048576));
echo admincfg_field('api_requests', 'Requests per minute', 'Per-client limit for API traffic.', admincfg_input('api_requests', $backendSettings['api']['requests_per_minute'] ?? 120, 'number', ['min' => 1, 'max' => 100000, 'step' => 1, 'required' => true]));
echo '</div><details class="admin-backend-advanced"'.(isset($_POST['save_backend_settings']) ? ' open' : '').'><summary>Advanced connection settings <span>Connection reuse &amp; trusted proxies</span></summary><div class="admin-config-grid">';
echo admincfg_field('database_shared', 'Connection reuse', 'Isolated connections preserve existing transaction boundaries; shared connections require compatible services.', admincfg_select('database_shared', ['0' => 'Isolated connections (recommended)', '1' => 'Share compatible connections'], ($backendSettings['database']['shared_connections'] ?? false) ? '1' : '0', false));
$backendPeerAddress = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$backendNormalized = method_exists(backend(), 'normalizeProxy') ? backend()->normalizeProxy($_SERVER) : $_SERVER;
$backendClientAddress = (string)($backendNormalized['REMOTE_ADDR'] ?? $backendPeerAddress);
$backendProxyHeader = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
$backendProxyHint = 'One IP address per line. Only these proxy addresses may forward player IPs and HTTPS status. Leave empty for a direct connection.'
    . ' This request arrived from ' . $backendEscape($backendPeerAddress)
    . ' and the session binds to ' . $backendEscape($backendClientAddress) . '.'
    . ($backendProxyHeader !== '' ? ' The proxy reported the client as ' . $backendEscape($backendProxyHeader) . '.' : '')
    . ($backendClientAddress === $backendPeerAddress ? ' The two are the same address, so this deployment is not behind a proxy that changes the address.'
        : ' Trust the proxy address above, or the session is bound to an address that may change on the next request.');
echo admincfg_field('trusted_proxies', 'Trusted reverse proxies', $backendProxyHint, '<textarea class="form-control" id="trusted_proxies" name="trusted_proxies" rows="4">'.$backendEscape(implode("\n", $backendSettings['security']['trusted_proxies'] ?? [])).'</textarea>');
echo '</div></details>';
echo '<div class="admin-backend-actions-bar">';
echo '<button class="btn btn-primary" type="submit" name="save_backend_settings" value="1"><i class="fas fa-save mr-1" aria-hidden="true"></i> Save API settings</button>';
echo '</div>';
echo '</form></section></div>';

// ==========================================
// Pane 3: Server Mode & Profiles
// ==========================================
echo '<div id="pane-server-mode" class="admin-backend-pane'.($activeTab==='server-mode'?' is-active':'').'" role="tabpanel">';
if(method_exists(backend(),'autoDraft')) {
    admin_autodraft_render($autodraftOutcome);
} else {
    echo '<div class="alert alert-info">Universal draft configuration is unavailable in this runtime.</div>';
}
echo '<p><a href="'.$backendBaseUrl.'&amp;tab=server-mode&amp;legacy_profiles=1">Open legacy profile migration tools</a></p>';
if (isset($_GET['legacy_profiles']) || isset($_GET['mode']) || isset($_POST['server_mode_action'])) {
    admin_server_mode_render($serverModeSelected, $serverModeCheck, $serverModeDetection);
}
echo '</div>';

// ==========================================
// Pane 4: System Modules
// ==========================================
echo '<div id="pane-modules" class="admin-backend-pane'.($activeTab==='modules'?' is-active':'').'" role="tabpanel">';
echo '<div class="admin-backend-modules-grid">';

$backendModuleItems = method_exists(backend(), 'modules') ? backend()->modules()->all() : [];
$websiteModuleItems = method_exists(backend(), 'legacyModules') ? backend()->legacyModules() : [];

echo '<p class="alert alert-info">OmniDragon Family is the replacement model for all modules. Registered backend members and website features are always active, and every feature owns its own configuration flag. These registries are not proof that every feature has migrated to a family-member contract.</p>';
foreach(['backend' => ['title' => 'OmniDragon Family — backend members', 'icon' => 'fas fa-network-wired', 'items' => $backendModuleItems, 'note' => 'Registered backend members are always active. This inventory is read-only.'], 'website' => ['title' => 'Website features — family migration', 'icon' => 'fas fa-globe', 'items' => $websiteModuleItems, 'note' => 'Website features are always active and each feature owns its own configuration flag. This inventory is read-only.']] as $group) {
    echo '<div class="admin-backend-card">';
    echo '<div class="admin-backend-card-header">';
    echo '<h3><i class="'.$group['icon'].' text-info mr-2" aria-hidden="true"></i> '.$group['title'].'</h3>';
    echo '<p>'.$group['note'].'</p>';
    echo '</div>';
    echo '<div class="table-responsive"><table class="table table-striped mb-0"><thead><tr><th>Module</th><th>Status</th><th>Controls</th></tr></thead><tbody>';
    if(empty($group['items'])) {
        echo '<tr><td colspan="3" class="text-muted">No modules registered in this scope.</td></tr>';
    } else {
        foreach($group['items'] as $item) {
            echo '<tr>';
            echo '<td><strong>'.$backendEscape($item['name'] ?? $item['id']).'</strong><br><small class="text-muted">'.$backendEscape($item['description'] ?? $item['id']).'</small></td>';
            echo '<td><span class="admin-backend-badge is-ok">Active</span></td>';
            echo '<td>';
            if(!empty($item['required'])) {
                echo '<span class="text-muted font-weight-bold">Required</span>';
            } else {
                echo '<span class="text-muted">Always active</span>';
            }
            echo '</td></tr>';
        }
    }
    echo '</tbody></table></div></div>';
}

echo '</div>'; // End modules grid
echo '</div>'; // End pane-modules

// ==========================================
// Pane 5: Universal Compatibility Matrix
// ==========================================
echo '<div id="pane-compatibility" class="admin-backend-pane'.($activeTab==='compatibility'?' is-active':'').'" role="tabpanel">';
$compatDashboard = new \WebEngine\Backend\Database\Universal\CompatibilityDashboard();
// Compatibility sync and connection checks require an explicit protected POST.
$compatRequested=($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['sdk_inspect']??null)==='compatibility'&&csrf_validate()&&\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??''));
$compatManager = null;
try {
    $compatManager = !$compatRequested ? null : (method_exists(backend(), 'universal')
    ? backend()->universal()
    : ((backend()->connections() instanceof \WebEngine\Backend\Database\ConnectionProvider)
        ? new \WebEngine\Backend\Database\Universal\UniversalDatabaseManager(backend()->connections(), backend()->config(), backend()->config()->cacheFile('universal-schema.cache.json'))
        : null));
} catch(Throwable $error) {
    echo '<div class="alert alert-warning">Database diagnostics are unavailable. Review connection configuration before retrying.</div>';
}
if ($compatManager !== null) {
    try {
        $compatOverview = $compatDashboard->getOverview($compatManager);
        echo $compatDashboard->renderTab($compatOverview, $backendBaseUrl.'&tab=compatibility');
    } catch(Throwable $error) {
        echo '<div class="alert alert-warning">Compatibility inspection could not complete. Review database configuration and retry. No readiness claim is available.</div>';
    }
} else {
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Database compatibility inspection</h3><p>Explicit diagnostics may query configured databases and refresh schema discovery cache. They do not apply schema migrations. The SDK overview itself performs no database probe.</p></div><form method="post" action="'.$backendBaseUrl.'&amp;tab=compatibility">'.csrf_field().'<input type="hidden" name="sdk_inspect" value="compatibility"><button class="btn btn-primary" type="submit">Inspect configured databases</button></form></section>';
}
// Commerce diagnostics belong to the inspection surface: the universal draft
// owns the contract, and this tab owns the evidence that the contract is
// usable. The action is the same guarded handler the draft uses.
$commerceDiagnostics = null;
$commerceDiagnosticsError = '';
try {
    $commerceDiagnostics = backend()->omniversalSdk()->serverModes()->commerceSetup();
} catch (Throwable $error) {
    $commerceDiagnosticsError = 'Commerce diagnostics are unavailable. Review the commerce contract in the universal draft before retrying.';
}
echo '<section class="admin-backend-card" id="sdk-commerce-diagnostics"><div class="admin-backend-card-header"><h3>Commerce diagnostics</h3><p>Commerce setup and configuration are done by the universal draft. This tab reports whether the contract it carries can serve the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces.</p></div>';
if ($commerceDiagnosticsError !== '') {
    echo '<div class="alert alert-warning">'.admincfg_escape($commerceDiagnosticsError).'</div>';
} else {
    echo '<dl><dt>Active commerce contract</dt><dd>'.admincfg_escape((string)($commerceDiagnostics['active'] ?? 'unknown')).'</dd><dt>Staged commerce contract</dt><dd>'.admincfg_escape((string)($commerceDiagnostics['draft'] ?? 'unknown')).'</dd></dl>';
    echo '<p>Configuration readiness only: database compatibility, item format approvals and transactional write readiness are not certified by this view. Missing or invalid mappings keep runtime commerce closed.</p>';
}
// The action always renders: the guarded handler owns the availability and
// reports what it could not reach.
echo '<form method="post" action="'.admincfg_escape($backendBaseUrl.'&tab=compatibility').'">'.csrf_field().'<input type="hidden" name="commerce_complete" value="1"><input type="hidden" name="revision" value="'.admincfg_escape((string)($commerceDiagnostics['revision'] ?? '')).'"><button class="btn btn-primary" type="submit" name="autodraft_action" value="commerce_diagnose">Run commerce diagnostics</button></form>';
if (is_array($GLOBALS['sdkCommerceResult'] ?? null)) echo '<details open><summary>Commerce diagnostics evidence</summary><pre>'.admincfg_escape(json_encode($GLOBALS['sdkCommerceResult'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)).'</pre></details>';
echo '</section>';
echo '</div>';

echo '</div>'; // End tab content
echo '</div>'; // End admin-backend-workspace

<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Admin workspace tests use memory-only services and never resolve a production connection.
 * --preview complete|incomplete|ambiguous prints self-contained HTML to stdout only.
 * Embedded CSS is local source; CSP blocks resources, scripts and form submission.
 */
$root = dirname(__DIR__, 2);
define('access', 'admincp');
define('__BASE_URL__', 'https://fixture.example.test/');
define('__PATH_ADMINCP_HOME__', 'https://fixture.example.test/admincp/');
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/admincp/inc/configuration.php';
require_once $root.'/admincp/inc/server-mode.php';

$checks = 0;
function smAdminCheck(bool $condition, string $label): void { global $checks; if(!$condition) throw new RuntimeException('FAIL: '.$label); $checks++; }
function smAdminThrows(callable $call, string $label): void { try { $call(); } catch(DomainException $error) { smAdminCheck(true, $label); return; } throw new RuntimeException('FAIL: '.$label); }
function smAdminDom(string $html): DOMXPath {
    $dom = new DOMDocument(); $prior = libxml_use_internal_errors(true); $dom->loadHTML('<?xml encoding="UTF-8"><main>'.$html.'</main>'); libxml_clear_errors(); libxml_use_internal_errors($prior); return new DOMXPath($dom);
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture-token">'; }
function csrf_validate(): bool { return ($_POST['csrf_token'] ?? null) === 'fixture-token'; }
function isLoggedIn(): bool { return true; }
function canAccessAdminCP($username): bool { return true; }
function config($name, $return = true) { return ['admins'=>['owner'=>100,'moderator'=>1], 'server_files'=>'xteam'][$name] ?? null; }
function message($kind, $text): void { echo '<div class="alert alert-'.admincfg_escape($kind).'">'.$text.'</div>'; }
function backend() { return $GLOBALS['smAdminBackend']; }

final class SmAdminModes
{
    public array $calls = [];
    public string $live = 'xteam';
    public bool $ready = true;
    public bool $databaseFailure = false;
    public bool $unexpectedFailure = false;
    public bool $vendorRegistered = false;
    public bool $draftDeleted = false;
    public bool $ambiguousDetection = false;
    public bool $typedDetection = false;
    public int $metadataFetchers = 0;
    public function active(): string { return $this->live; }
    public function adapter(?string $id=null): array { return $this->profiles()[$id??$this->live]; }
    public function revision(): string { return 'fixture-revision'; }
    public function profiles(): array {
        $profiles = [
            'xteam'=>['name'=>'X-Team <script>alert(1)</script>', 'base'=>'xteam', 'file'=>'xteam.tables.php', 'editable'=>true, 'custom'=>false, 'activated'=>true, 'pending'=>true],
            'igcn'=>['name'=>'IGCN', 'base'=>'igcn', 'file'=>'igcn.tables.php', 'editable'=>true, 'custom'=>false, 'activated'=>true, 'pending'=>false],
            'mudevs-s21'=>['name'=>'MUDevs S21', 'base'=>'xteam', 'file'=>'xteam.tables.php', 'editable'=>true, 'custom'=>!$this->vendorRegistered, 'activated'=>false, 'pending'=>true],
            'mspro'=>['name'=>'MSPRO v17 Season 6', 'base'=>'xteam', 'file'=>'xteam.tables.php', 'editable'=>true, 'custom'=>true, 'activated'=>false, 'pending'=>true],
            'deployed'=>['name'=>'Deployed adapter', 'base'=>'deployed', 'file'=>'deployed.tables.php', 'editable'=>false, 'custom'=>false, 'activated'=>true, 'pending'=>false],
            'test-draft'=>['name'=>'Custom draft', 'base'=>'xteam', 'file'=>'xteam.tables.php', 'editable'=>true, 'custom'=>true, 'activated'=>false, 'pending'=>true, 'deletable'=>$this->live !== 'test-draft'],
            'kayito97k'=>['name'=>'Kayito 0.97k', 'base'=>'kayito97k', 'file'=>'kayito97k.tables.php', 'editable'=>true, 'custom'=>false, 'activated'=>false, 'pending'=>true],
        ];
        if($this->draftDeleted) unset($profiles['test-draft']);
        return $profiles;
    }
    public function draft(string $id): array { return ['name'=>$this->profiles()[$id]['name'], 'base'=>$this->profiles()[$id]['base'], 'notes'=>'Notes <img src=x onerror=alert(1)>', 'mappings'=>[]]; }
    public function catalog(string $id): array {
        if($id === 'deployed') throw new RuntimeException('Catalog must not be requested for deployed adapters.');
        return ['_TBL_MI_'=>['label'=>'Accounts <script>alert(2)</script>', 'connection'=>'Me_MuOnline', 'table'=>['key'=>'_TBL_MI_', 'default'=>'MEMB_INFO', 'value'=>'MEMB_INFO'], 'columns'=>['_CLMN_USERNM_'=>['label'=>'Username', 'default'=>'memb___id', 'value'=>'account_name'], '_CLMN_PASSWD_'=>['label'=>'Password column', 'default'=>'memb__pwd', 'value'=>'pass" onmouseover="alert(1)']]]];
    }
    public function saveDraft(string $id, string $name, string $base, string $notes, array $mappings, string $revision): void { $this->calls[] = ['save', $id, $name, $base, $notes, $mappings, $revision]; }
    public function metadataFetcher($connections): callable { $this->metadataFetchers++; return static function(string $connection): array { return []; }; }
    public function detectDraft(callable $fetcher, string $base = '', ?string $revision = null): array {
        $this->calls[] = ['detect', $base, $revision];
        if($this->databaseFailure) throw new DomainException('Game database metadata is unavailable.', 0, new RuntimeException('SQL password: fixture-secret'));
        if($this->unexpectedFailure) throw new RuntimeException('SQL password: fixture-secret');
        $report = [
            'base'=>$this->ambiguousDetection && $base === '' ? '' : ($base === '' ? 'xteam' : $base),
            'candidates'=>[['id'=>'xteam', 'name'=>'X-Team <img src=x onerror=alert(1)>', 'score'=>87, 'matched'=>2, 'total'=>3], ['id'=>'igcn','name'=>'IGCN','score'=>87,'matched'=>2,'total'=>3]],
            'mappings'=>['_TBL_MI_'=>'Accounts', '_CLMN_USERNM_'=>'login_name', '_CLMN_PASSWD_'=>'pass" onmouseover="alert(1)'],
            'groups'=>[['label'=>'Accounts <script>alert(1)</script>', 'connection'=>'Me_MuOnline', 'table'=>'Accounts', 'status'=>'matched', 'columns'=>[
                ['key'=>'_CLMN_USERNM_', 'label'=>'Username', 'value'=>'login_name', 'status'=>'matched'],
                ['key'=>'_CLMN_PASSWD_', 'label'=>'Password <img src=x onerror=alert(1)>', 'value'=>'memb__pwd', 'status'=>'missing'],
                ['key'=>'_CLMN_EMAIL_', 'label'=>'Email', 'value'=>'mail_addr', 'status'=>'ambiguous'],
            ], 'alternatives'=>['Accounts', 'Accounts <img src=x onerror=alert(1)>']]],
            'complete'=>false,
            'warnings'=>['Review <script>alert(1)</script> the password format.'],
        ];
        if($this->typedDetection) {
            $report['mappings']['_CLMN_PASSWD_'] = 'memb__pwd';
            $report['mappings']['_CLMN_EMAIL_'] = 'mail_addr';
            $report['groups'][0]['key'] = '_TBL_MI_';
            $report['groups'][0]['options'] = [
                ['value'=>'Accounts','source'=>'default','compatibility'=>'partial','matched'=>2,'total'=>3,'coverage'=>67],
                ['value'=>'LegacyAccounts','source'=>'structure','compatibility'=>'compatible','matched'=>3,'total'=>3,'coverage'=>100],
                ['value'=>'WrongAccounts','source'=>'structure','compatibility'=>'incompatible','matched'=>0,'total'=>3,'coverage'=>0],
            ];
            $report['groups'][0]['evidence'] = ['column_count'=>5,'matched'=>2,'total'=>3,'coverage'=>67];
            $report['groups'][0]['columns'][0]['options'] = [
                ['value'=>'login_name','source'=>'default','compatibility'=>'compatible','data_type'=>'varchar','max_length'=>10],
                ['value'=>'login_alias','source'=>'alias','compatibility'=>'compatible','data_type'=>'varchar','max_length'=>10],
                ['value'=>'account_lookup','source'=>'type-only','compatibility'=>'compatible','data_type'=>'varchar','max_length'=>10],
                ['value'=>'account_key" onmouseover="alert(1)','source'=>'type-only','compatibility'=>'incompatible','data_type'=>'int','max_length'=>4],
            ];
            $report['groups'][0]['columns'][0]['evidence'] = ['data_type'=>'varchar','max_length'=>10,'expected_type'=>'text'];
            $report['groups'][0]['columns'][1]['status'] = 'incompatible';
            $report['groups'][0]['columns'][1]['options'] = [['value'=>'memb__pwd','source'=>'default','compatibility'=>'incompatible','data_type'=>'int','max_length'=>4], ['value'=>'password_text','source'=>'type-only','compatibility'=>'compatible','data_type'=>'varchar','max_length'=>10]];
            $report['groups'][0]['columns'][1]['evidence'] = ['data_type'=>'int','max_length'=>4,'expected_type'=>'text <img src=x onerror=alert(1)>'];
            $report['groups'][0]['columns'][2]['options'] = [];
        }
        return $report;
    }
    public function deleteDraft(string $id, string $revision): string {
        if($id !== 'test-draft' || $this->draftDeleted || $this->live === $id) throw new DomainException('Only inactive custom drafts can be deleted.');
        $this->calls[] = ['delete', $id, $revision]; $this->draftDeleted = true; return $this->live;
    }
    public function check(string $id, callable $fetcher): array {
        $this->calls[] = ['check', $id];
        if($this->databaseFailure) throw new DomainException('Game database metadata is unavailable.', 0, new RuntimeException('SQL password: fixture-secret'));
        if($this->unexpectedFailure) throw new RuntimeException('SQL password: fixture-secret');
        return ['ok'=>$this->ready, 'groups'=>[['label'=>'Accounts', 'connection'=>'Me_MuOnline', 'table'=>'MEMB_INFO', 'ok'=>$this->ready, 'errors'=>$this->ready ? [] : ['Missing column <img src=x onerror=alert(1)>']]]];
    }
    public function activate(string $id, string $revision, callable $fetcher): void { $this->calls[] = ['activate', $id, $revision]; $this->live = $id; }
    public function selectRegistered(string $id, string $revision): void { $this->calls[] = ['select_registered', $id, $revision]; $this->live = $id; }
    public function kayitoGuidStatus(?string $id=null, ?array $metadata=null): array {
        return ['applicable'=>$id === 'kayito97k', 'status'=>'pending', 'installed'=>false, 'can_install'=>true, 'label'=>'Kayito 0.97k Numeric Account GUID Addon', 'message'=>'Fix required'];
    }
    public function installKayitoGuidFix($connections, string $id='kayito97k'): array {
        $this->calls[] = ['install_kayito_identity', $id];
        return ['ok'=>true, 'message'=>'Kayito 0.97k GUID compatibility addon installed successfully.'];
    }
}
final class SmAdminLogger
{
    public array $audits = [];
    public array $errors = [];
    public function audit(string $action, $actor, string $id, array $context = []): void { $this->audits[] = [$action,$actor,$id,$context]; }
    public function error(string $reference, Throwable $error): void { $this->errors[] = [$reference,get_class($error)]; }
}
// Reading a connection-provider object is safe; no connection should be acquired by the mocked fetcher.
final class SmAdminRoutedBackend
{
    public SmAdminModes $modes;
    public SmAdminLogger $log;
    public bool $draftActive = false;
    public function __construct() { $this->modes = new SmAdminModes(); $this->log = new SmAdminLogger(); }
    public function serverModes(): SmAdminModes { return $this->modes; }
    public function autoDraft() { $owner = $this; return new class($owner) {
        private SmAdminRoutedBackend $owner;
        public function __construct(SmAdminRoutedBackend $owner) { $this->owner = $owner; }
        public function enabled(): bool { return $this->owner->draftActive; }
        public function revision(): string { return str_repeat('a',64); }
    }; }
    public function config() { return new class {
        public function json(string $name): array { return []; }
        public function legacy(): array { return []; }
    }; }
    public function logger(): SmAdminLogger { return $this->log; }
    public function connections() { return new stdClass(); }
    public function settings(): array { return ['api'=>['enabled'=>true,'max_body_bytes'=>1048576,'requests_per_minute'=>120], 'database'=>['shared_connections'=>false], 'security'=>['trusted_proxies'=>[]]]; }
    public function modules() { return new class { public function all(): array { return []; } }; }
    public function legacyModules(): array { return []; }
}
function smAdminRender(string $id = 'xteam', ?array $result = null, ?array $detection = null, string $actor = 'owner'): string {
    $_GET = []; $_POST = []; $_SESSION = ['username'=>$actor]; $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start(); admin_server_mode_render($id, $result, $detection); return ob_get_clean();
}
function smAdminRoute(array $post, string $actor = 'owner'): string {
    global $root; $_GET = []; $_POST = $post; $_SESSION = ['username'=>$actor]; $_SERVER['REQUEST_METHOD'] = 'POST';
    ob_start(); include $root.'/admincp/modules/backend.php'; return ob_get_clean();
}

try {
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend();
    require_once $root.'/admincp/inc/autodraft.php';
    $_SESSION = ['username'=>'owner']; $_POST = []; $_GET = [];
    ob_start(); admin_autodraft_render(); $standaloneHtml = ob_get_clean();
    smAdminCheck(strpos($standaloneHtml, 'Universal website draft') !== false && strpos($standaloneHtml, 'name="contract_json"') !== false, 'Standalone workspace renders its editable contract without profile selection.');
    smAdminCheck(backend()->modes->calls === [], 'Standalone workspace does not query the profile service.');
    $emptyDom = smAdminDom($standaloneHtml);
    smAdminCheck($emptyDom->query('//form[contains(@action,"tab=server-mode#universal-draft")]')->length === 2, 'Easy Setup and advanced forms explicitly post back to the requested tab.');
    smAdminCheck($emptyDom->query('//button[@name="autodraft_action" and @value="autoconfigure"]')->length === 1, 'One-click AutoConfigure is available with no existing draft.');
    smAdminCheck($emptyDom->query('//button[@value="autoconfigure"]/ancestor::details')->length===0, 'Easy Setup is visible without opening advanced controls.');
    smAdminCheck($emptyDom->query('//textarea[@name="contract_json"]/ancestor::details')->length===1, 'JSON editing is optional and collapsed into advanced controls.');
    smAdminCheck($emptyDom->query('//button[@value="commerce"]')->length===0,'No garbled commerce buttons; commerce is fused into the single autoconfigure action.');
    smAdminCheck($emptyDom->query('//input[starts-with(@name,"mapping_overrides[")]')->length > 20 && $emptyDom->query('//select[@name="server_files"]')->length === 0, 'Easy Setup offers semantic mapping corrections rather than server profile selection.');
    smAdminCheck($emptyDom->query('//button[@name="autodraft_action" and @value="activate" and @disabled]')->length === 1 && $emptyDom->query('//button[@name="autodraft_action" and @value="check" and @disabled]')->length === 1, 'No-draft workspace disables check and activation instead of offering unusable actions.');
    $_POST = ['contract_json'=>''];
    $generatedContract = ['version'=>1,'mappings'=>['_TBL_MI_'=>'ImportedAccounts']];
    ob_start(); admin_autodraft_render(['contract'=>$generatedContract,'notice'=>'Imported inactive draft.']); $importedHtml = ob_get_clean();
    $importedDom = smAdminDom($importedHtml);
    smAdminCheck(json_decode($importedDom->query('//textarea[@name="contract_json"]')->item(0)->textContent, true) === $generatedContract, 'Successful import replaces empty submitted editor with the generated saved contract.');
    smAdminCheck($importedDom->query('//button[@name="autodraft_action" and @value="activate" and not(@disabled)]')->length === 1, 'Successful creation enables the separate fresh-check activation action.');
    $reviewWarning = 'The draft does not declare the capability "legacy_only", which the current runtime grants. It will be unsupported after activation.';
    ob_start(); admin_autodraft_render(['notice'=>'Database check passed. Review the contract before activation.','authority'=>['capabilities'=>['granted'=>['shared'],'omitted'=>['legacy_only']],'limits'=>['granted'=>[]]],'warnings'=>[$reviewWarning]]); $reviewHtml = ob_get_clean();
    $reviewDom = smAdminDom($reviewHtml);
    smAdminCheck($reviewDom->query('//ul/li[contains(text(),"does not declare the capability")]')->length === 1, 'The activation review shows the capability difference the draft introduces.');
    smAdminCheck(strpos($reviewHtml, 'legacy_only') !== false, 'The review warning names the capability that changes.');
    ob_start(); admin_autodraft_render(['warnings'=>['Review <script>alert(1)</script> the omitted capability.']]); $reviewEscapeHtml = ob_get_clean();
    smAdminCheck(strpos($reviewEscapeHtml, '<script>alert(1)</script>') === false && strpos($reviewEscapeHtml, '&lt;script&gt;') !== false, 'Authority review warnings are escaped in the activation screen.');
    $_POST = ['contract_json'=>'{"invalid-edit":'];
    ob_start(); admin_autodraft_render(); $invalidHtml = ob_get_clean();
    smAdminCheck(smAdminDom($invalidHtml)->query('//textarea[@name="contract_json"]')->item(0)->textContent === $_POST['contract_json'], 'Failed editing preserves submitted JSON for correction.');
    smAdminThrows(static function(): void { admin_autodraft_submit(['autodraft_action'=>'create','revision'=>str_repeat('a',64),'contract_json'=>'{}']); }, 'Missing creator behavior is rejected before acquiring database connections.');
    $_POST = []; $_GET = ['module'=>'backend','tab'=>'server-mode']; $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start(); include $root.'/admincp/modules/backend.php'; $standaloneRoute = ob_get_clean();
    $routeDom = smAdminDom($standaloneRoute);
    smAdminCheck($routeDom->query('//*[@id="pane-server-mode" and contains(@class,"is-active")]//*[@id="universal-draft"]')->length === 1, 'Exact backend server-mode GET route renders the standalone workspace in its active pane.');
    smAdminCheck(backend()->modes->calls === [], 'Exact standalone GET route does not request legacy profile catalogs.');
    $_GET = ['module'=>'backend','tab'=>'compatibility']; $_POST = [];
    ob_start(); include $root.'/admincp/modules/backend.php'; $compatibilityRoute = ob_get_clean();
    $compatibilityDom = smAdminDom($compatibilityRoute);
    smAdminCheck($compatibilityDom->query('//*[@id="sdk-commerce-diagnostics"]')->length === 1, 'The database diagnostics tab carries the commerce diagnostics.');
    smAdminCheck($compatibilityDom->query('//*[@id="sdk-commerce-diagnostics"]//button[@name="autodraft_action" and @value="commerce_diagnose"]')->length === 1, 'The commerce diagnostics action lives in the database diagnostics tab.');
    smAdminCheck($compatibilityDom->query('//*[@id="sdk-commerce-diagnostics"]//button[@value="commerce_prepare"]')->length === 0, 'The database diagnostics tab offers no commerce setup action.');
    $_GET = ['module'=>'backend','tab'=>'server-mode'];
    $_SESSION = ['username'=>'moderator'];
    try { admin_autodraft_submit(['autodraft_action'=>'check','revision'=>str_repeat('a',64)]); throw new RuntimeException('Non-owner accepted by universal draft.'); }
    catch (DomainException $error) { smAdminCheck(strpos($error->getMessage(), 'Only the website owner')!==false, 'Universal draft mutations enforce owner access before discovery.'); }
    ob_start(); admin_autodraft_render(); $moderatorHtml = ob_get_clean();
    smAdminCheck(smAdminDom($moderatorHtml)->query('//form')->length === 0, 'Non-owner workspace explains access without displaying mutation forms.');
    if(($argv[1] ?? '') === '--preview') {
        $scenario = $argv[2] ?? 'incomplete';
        if(count($argv) > 3 || !in_array($scenario, ['complete','incomplete','ambiguous'], true)) throw new InvalidArgumentException('Preview must be complete, incomplete or ambiguous.');
        $_GET = []; $_POST = []; $_SESSION = ['username'=>'owner']; $_SERVER['REQUEST_METHOD'] = 'GET';
        $detection = [
            'base'=>$scenario === 'ambiguous' ? '' : 'xteam', 'candidate_id'=>'my-mu-server', 'candidate_name'=>'My MU Online server',
            'candidates'=>[['id'=>'xteam','name'=>'X-Team','score'=>$scenario === 'complete' ? 100 : 88,'matched'=>$scenario === 'complete' ? 7 : 5,'total'=>7], ['id'=>'igcn','name'=>'IGCN','score'=>$scenario === 'ambiguous' ? 88 : 75,'matched'=>5,'total'=>7]],
            'mappings'=>['_TBL_MI_'=>'MEMB_INFO','_CLMN_USERNM_'=>'memb___id','_CLMN_PASSWD_'=>'memb__pwd','_CLMN_EMAIL_'=>'mail_addr','_TBL_CHR_'=>'Character','_CLMN_CHR_NAME_'=>'Name','_CLMN_CHR_LVL_'=>'cLevel'],
            'groups'=>[
                ['label'=>'Accounts','connection'=>'Me_MuOnline','table'=>'MEMB_INFO','status'=>'matched','columns'=>[
                    ['key'=>'_CLMN_USERNM_','label'=>'Username','value'=>'memb___id','status'=>'matched'],
                    ['key'=>'_CLMN_PASSWD_','label'=>'Password','value'=>'memb__pwd','status'=>$scenario === 'complete' ? 'matched' : 'missing'],
                    ['key'=>'_CLMN_EMAIL_','label'=>'Email address','value'=>'mail_addr','status'=>$scenario === 'complete' ? 'matched' : 'ambiguous'],
                ],'alternatives'=>$scenario === 'complete' ? [] : ['MEMB_INFO','CustomAccounts']],
                ['label'=>'Characters','connection'=>'MuOnline','table'=>'Character','status'=>'matched','columns'=>[
                    ['key'=>'_CLMN_CHR_NAME_','label'=>'Character name','value'=>'Name','status'=>'matched'],
                    ['key'=>'_CLMN_CHR_LVL_','label'=>'Level','value'=>'cLevel','status'=>'matched'],
                ],'alternatives'=>[]],
            ],
            'complete'=>$scenario === 'complete',
            'warnings'=>$scenario === 'complete' ? [] : [$scenario === 'ambiguous' ? 'X-Team and IGCN have equal schema evidence. Select the adapter that matches your game server behavior.' : 'The password column was not detected. The email column has multiple possible matches. Review these mappings in the saved draft.'],
        ];
        foreach($detection['groups'] as &$group) {
            $group['key'] = $group['label'] === 'Accounts' ? '_TBL_MI_' : '_TBL_CHR_';
            $total = count($group['columns']);
            $matched = count(array_filter($group['columns'], static function(array $field): bool { return $field['status'] === 'matched'; }));
            $group['options'] = [
                ['value'=>$group['table'],'source'=>'default','compatibility'=>$matched === $total ? 'compatible' : 'partial','matched'=>$matched,'total'=>$total],
                ['value'=>'custom_'.str_repeat('table_',19).'records','source'=>'structure','compatibility'=>'partial','matched'=>1,'total'=>$total],
            ];
            $group['evidence'] = ['column_count'=>$total + 2,'matched'=>$matched,'total'=>$total];
            foreach($group['columns'] as &$column) {
                $numeric = $column['key'] === '_CLMN_CHR_LVL_';
                $type = $numeric ? 'int' : 'varchar'; $length = $numeric ? 4 : 10;
                $column['evidence'] = ['data_type'=>$type,'max_length'=>$length,'expected_type'=>$numeric ? 'number' : 'text'];
                $column['options'] = [];
                if($column['status'] !== 'missing') $column['options'][] = ['value'=>$column['value'],'source'=>'default','compatibility'=>'compatible','data_type'=>$type,'max_length'=>$length];
                if(!$numeric) $column['options'][] = ['value'=>'custom_'.strtolower(trim($column['key'],'_')),'source'=>'type-only','compatibility'=>'compatible','data_type'=>'varchar','max_length'=>50];
                $column['options'][] = ['value'=>'custom_'.str_repeat('long_',23).'column','source'=>'type-only','compatibility'=>'compatible','data_type'=>$type,'max_length'=>$length];
                $column['options'][] = ['value'=>'row_identifier','source'=>'type-only','compatibility'=>$numeric ? 'compatible' : 'incompatible','data_type'=>'int','max_length'=>4];
            }
            unset($column);
        }
        unset($group);
        ob_start();
        echo '<section id="server-mode" class="server-mode-workspace">';
        admin_server_mode_creator(['xteam'=>'X-Team','igcn'=>'IGCN'], 'fixture-revision', $detection);
        admin_server_mode_detection_results('fixture-revision', $detection, ['xteam'=>'X-Team','igcn'=>'IGCN']);
        echo '</section>';
        $previewHtml = ob_get_clean();
        $previewHtml = preg_replace('/href="[^"#][^"]*"/i', 'href="#"', $previewHtml);
        $previewCss = '';
        foreach(['style.min.css','components/shared.css','components/admin-inline.css','components/admin-configuration.css','components/admin-palette.css','components/admin-server-mode.css'] as $relative) $previewCss .= file_get_contents($root.'/admincp/css/'.$relative)."\n";
        $previewCss = preg_replace('/@import\s+[^;]+;/i', '', $previewCss);
        $previewCss = preg_replace('/url\([^)]*\)/i', 'none', $previewCss);
        echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; form-action \'none\'; base-uri \'none\'"><title>Server Mode Draft Creator synthetic preview</title><style>'.$previewCss.'</style></head><body class="admincp-compact"><div id="main-wrapper"><main class="page-wrapper"><div class="container-fluid">'.$previewHtml.'</div></main></div></body></html>';
        exit;
    }
    $html = smAdminRender(); $xpath = smAdminDom($html);
    smAdminCheck(strpos($html, 'Active profile') !== false, 'Without an activated draft the selected server profile is presented as the active profile.');
    backend()->draftActive = true;
    $draftAuthorityHtml = smAdminRender();
    backend()->draftActive = false;
    smAdminCheck(strpos($draftAuthorityHtml, 'Compatibility authority') !== false, 'An activated draft is presented as the compatibility authority.');
    smAdminCheck(strpos($draftAuthorityHtml, 'Rollback selection') !== false || strpos($draftAuthorityHtml, 'Rollback + draft') !== false, 'The server profile is presented as the rollback selection beside an activated draft.');
    smAdminCheck(strpos($draftAuthorityHtml, 'not in force') !== false, 'The server mode screen states that the profile beside a draft is not in force.');
    smAdminCheck($xpath->query('//input[starts-with(@name,"mappings[")]')->length === 3, 'Every catalog table and column has an editable mapping input.');
    smAdminCheck($xpath->query('//input[@name="mappings[_CLMN_PASSWD_]"]')->item(0)->getAttribute('value') === 'pass" onmouseover="alert(1)', 'Attribute values are preserved as escaped text.');
    smAdminCheck($xpath->query('//*[@onmouseover or @onerror] | //img | //script[not(@src)]')->length === 0, 'Names, notes, labels and values cannot inject executable markup.');
    smAdminCheck($xpath->query('//input[@data-server-default]')->length === 3 && $xpath->query('//button[@data-server-reset]')->length === 3, 'Each mapping provides a reviewed base default and reset action.');
    smAdminCheck($xpath->query('//button[@name="server_mode_action" and @value="activate"]')->length === 0, 'Activation is not offered before a passing database check.');
    smAdminCheck($xpath->query('//*[@id="server-mode-creator"]//button[@name="server_mode_action" and @value="detect"]')->length === 1, 'Owners have a native Custom Draft Creator metadata-detection form.');
    smAdminCheck($xpath->query('//*[@id="server-mode-creator"]//option[@value="" and @selected]')->length === 1, 'Custom Draft Creator defaults to automatic adapter detection.');
    smAdminCheck($xpath->query('//form[@id="server-mode-manual-create"]//button[@value="create"]')->length === 1 && $xpath->query('//*[@id="manual-server-profile-id" and @maxlength="48"]')->length === 1, 'Owners retain manual inactive draft creation from adapter defaults without database access.');
    smAdminCheck($xpath->query('//form[@id="server-mode-manual-create"]//option[@value=""]')->length === 0, 'Manual creation requires a reviewed explicit base instead of the automatic detection choice.');
    smAdminCheck(smAdminDom(smAdminRender('xteam', null, null, 'moderator'))->query('//*[@id="server-mode-creator"]')->length === 0, 'Nonowners are not offered the Custom Draft Creator.');
    smAdminCheck($xpath->query('//button[@value="delete"]')->length === 0, 'The active default never renders a delete button.');
    smAdminCheck(smAdminDom(smAdminRender('igcn'))->query('//button[@value="delete"]')->length === 0, 'Inactive defaults never render a delete button.');
    $deleteDom = smAdminDom(smAdminRender('test-draft'));
    smAdminCheck($deleteDom->query('//form[@method="post"]//button[@name="server_mode_action" and @value="delete" and contains(@class,"btn-danger")]')->length === 1, 'Custom saved drafts render a red native POST deletion control.');
    $deleteForm = $deleteDom->query('//button[@value="delete"]/ancestor::form')->item(0);
    smAdminCheck($deleteDom->query('.//input[@name="csrf_token" and @value="fixture-token"]', $deleteForm)->length === 1 && $deleteDom->query('.//input[@name="revision" and @value="fixture-revision"]', $deleteForm)->length === 1 && $deleteDom->query('.//input[@name="profile_id" and @value="test-draft"]', $deleteForm)->length === 1, 'Deletion submits the existing CSRF token, revision and selected profile ID.');
    smAdminCheck($deleteDom->query('.//input[@name="server_mode_delete_confirm" and @value="1" and @required]', $deleteForm)->length === 1, 'Deletion requires confirmation without JavaScript.');
    smAdminCheck($deleteDom->query('//form//form')->length === 0, 'Draft deletion is a separate form from saving and checking mappings.');
    backend()->modes->live = 'test-draft';
    smAdminCheck(smAdminDom(smAdminRender('test-draft'))->query('//button[@value="delete"]')->length === 0, 'An active custom draft has no deletion control.');
    backend()->modes->live = 'xteam';
    $ids = []; foreach($xpath->query('//*[@id]') as $node) { $id = $node->getAttribute('id'); smAdminCheck(!isset($ids[$id]), 'Control ID is unique: '.$id); $ids[$id] = true; }
    $depth = 0; preg_match_all('/<\/?form\b[^>]*>/i', $html, $forms); foreach($forms[0] as $tag) { $depth += strpos($tag, '</') === 0 ? -1 : 1; smAdminCheck($depth >= 0 && $depth <= 1, 'Forms are never nested.'); } smAdminCheck($depth === 0, 'All forms are closed.');
    $draft = smAdminRender('mudevs-s21'); smAdminCheck(strpos($draft, 'Season 21 preparation profile') !== false, 'Future Season 21 draft clearly communicates verification requirements.');
    smAdminCheck(strpos(smAdminRender('mspro'), 'MSPRO v17 Season 6 preparation profile') !== false, 'MSPRO draft explains the database target and inherited adapter before activation.');
    backend()->modes->vendorRegistered = true; smAdminCheck(strpos(smAdminRender('mudevs-s21'), 'Season 21 preparation profile') === false, 'A future deployed vendor adapter is not mislabeled as an unverified draft.');
    backend()->modes->vendorRegistered = false;
    $deployed = smAdminRender('deployed'); $deployedDom = smAdminDom($deployed);
    smAdminCheck($deployedDom->query('//input[starts-with(@name,"mappings[")]')->length === 0, 'Adapters without a mapping catalog remain uneditable.');
    smAdminCheck($deployedDom->query('//button[@value="select_registered"]')->length === 1 && $deployedDom->query('//button[@value="check"]')->length === 0, 'Trusted deployed adapters retain an explicit selection action.');

    $post = ['csrf_token'=>'fixture-token','server_mode_action'=>'save','profile_id'=>'xteam','revision'=>'fixture-revision','profile_name'=>'Fixture profile','profile_base'=>'xteam','profile_notes'=>'No secrets','mappings'=>['_TBL_MI_'=>'Accounts']];
    $_SESSION = ['username'=>'owner']; admin_server_mode_submit($post);
    smAdminCheck(backend()->modes->calls[0][0] === 'save' && backend()->modes->calls[0][5] === ['_TBL_MI_'=>'Accounts'], 'Draft save delegates only mapping data to the service.');
    smAdminCheck(backend()->modes->live === 'xteam', 'Saving a draft never switches the active profile.');
    smAdminCheck(strpos(json_encode(backend()->log->audits), 'Accounts') === false, 'Audit context excludes mapping values.');
    $_SESSION = ['username'=>'moderator']; smAdminThrows(static function()use($post): void { admin_server_mode_submit($post); }, 'Nonowners cannot save Server Mode drafts.');
    $_SESSION = ['username'=>'owner'];
    $activate = ['server_mode_action'=>'activate','profile_id'=>'mudevs-s21','revision'=>'fixture-revision'];
    smAdminThrows(static function()use($activate): void { admin_server_mode_submit($activate); }, 'Activation enforces reviewed-services confirmation on the server.');
    $activate['server_mode_confirm'] = '1'; admin_server_mode_submit($activate);
    smAdminCheck(backend()->modes->live === 'mudevs-s21' && end(backend()->modes->calls)[0] === 'activate', 'Reviewed activation delegates the atomic fresh check to the service.');
    admin_server_mode_submit(['server_mode_action'=>'select_registered','profile_id'=>'deployed','revision'=>'fixture-revision']);
    smAdminCheck(backend()->modes->live === 'deployed', 'Deployed adapter selection uses the dedicated service method.');

    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend();
    $checkPost = ['csrf_token'=>'fixture-token','server_mode_action'=>'check','profile_id'=>'xteam','revision'=>'fixture-revision'];
    $passing = smAdminRoute($checkPost); $passingDom = smAdminDom($passing);
    smAdminCheck($passingDom->query('//button[@name="server_mode_action" and @value="activate"]')->length === 1, 'Routed authenticated database check reveals the legacy activation form only on success.');
    smAdminCheck($passingDom->query('//input[@name="server_mode_confirm" and @required]')->length === 1, 'Activation form requires administrator review.');
    smAdminCheck(backend()->modes->calls === [['check','xteam']], 'Checking through the real controller never activates or saves.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend();
    $invalid = $checkPost; $invalid['csrf_token'] = 'bad-token'; $badToken = smAdminRoute($invalid);
    smAdminCheck(backend()->modes->calls === [] && strpos($badToken, 'Reference:') !== false, 'Invalid routed CSRF requests cannot reach Server Mode actions.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); smAdminRoute($checkPost, 'moderator');
    smAdminCheck(backend()->modes->calls === [], 'The routed controller enforces owner access before any metadata check.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->ready = false;
    $failed = smAdminRoute($checkPost); $failedDom = smAdminDom($failed);
    smAdminCheck($failedDom->query('//button[@name="server_mode_action" and @value="activate"]')->length === 0 && strpos($failed, 'Database check needs attention') !== false, 'Missing database columns prevent legacy activation in the workspace.');
    smAdminCheck($failedDom->query('//img | //*[@onerror]')->length === 0, 'Database check errors are escaped.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->databaseFailure = true;
    $failure = smAdminRoute($checkPost);
    smAdminCheck(strpos($failure, 'Game database metadata is unavailable.') !== false && strpos($failure, 'Reference:') !== false, 'Expected database failures include a request reference.');
    smAdminCheck(count(backend()->log->errors) === 1 && preg_match('/^[a-f0-9]{16}$/D', backend()->log->errors[0][0]) === 1, 'Database failures are logged with a random request ID.');
    smAdminCheck(strpos($failure, 'fixture-secret') === false && strpos(json_encode(backend()->log->errors), 'fixture-secret') === false, 'Database exception details and secrets never appear in output or safe logs.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->unexpectedFailure = true;
    $failure = smAdminRoute($checkPost);
    smAdminCheck(strpos($failure, 'fixture-secret') === false && strpos($failure, 'Reference:') !== false, 'Unexpected service errors are sanitized and referenced.');

    $deletePost = ['csrf_token'=>'fixture-token','server_mode_action'=>'delete','profile_id'=>'test-draft','revision'=>'fixture-revision','server_mode_delete_confirm'=>'1'];
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend();
    $invalid = $deletePost; $invalid['csrf_token'] = 'bad-token'; smAdminRoute($invalid);
    smAdminCheck(!backend()->modes->draftDeleted && backend()->modes->calls === [] && backend()->log->audits === [], 'Routed deletion with invalid CSRF cannot mutate or audit a success.');
    smAdminRoute($deletePost, 'moderator');
    smAdminCheck(!backend()->modes->draftDeleted && backend()->modes->calls === [], 'Routed deletion is restricted to the website owner.');
    foreach([null, '0', ['1']] as $confirmation){
        $unconfirmed = $deletePost; $unconfirmed['server_mode_delete_confirm'] = $confirmation; smAdminRoute($unconfirmed);
        smAdminCheck(!backend()->modes->draftDeleted && backend()->modes->calls === [], 'Missing, false and malformed confirmations cannot delete a draft.');
    }
    $protected = $deletePost; $protected['profile_id'] = 'igcn'; smAdminRoute($protected);
    smAdminCheck(!backend()->modes->draftDeleted && backend()->log->audits === [], 'A service rejection of default deletion is not audited as success.');
    backend()->modes->live = 'test-draft'; smAdminRoute($deletePost);
    smAdminCheck(!backend()->modes->draftDeleted && backend()->modes->calls === [], 'A direct routed request cannot delete the active custom profile.');
    backend()->modes->live = 'xteam'; $_SESSION = ['username'=>'owner'];
    $deleted = admin_server_mode_submit($deletePost);
    smAdminCheck(backend()->modes->calls === [['delete','test-draft','fixture-revision']] && backend()->modes->draftDeleted, 'Deletion delegates the selected draft and submitted revision to the atomic service.');
    smAdminCheck($deleted['id'] === 'xteam' && isset($deleted['notice']) && backend()->modes->live === 'xteam', 'Successful deletion redirects to the unchanged active profile with a notice.');
    smAdminCheck(backend()->log->audits === [['server_mode.delete','owner','test-draft',[]]], 'Only successful deletion is audited with the actor and profile ID.');
    smAdminCheck(backend()->modes->metadataFetchers === 0, 'Draft deletion and rejected deletion requests never resolve database metadata.');
    $afterDelete = smAdminDom(smAdminRender('test-draft'));
    smAdminCheck($afterDelete->query('//a[contains(@class,"server-mode-profile") and contains(@href,"mode=test-draft")]')->length === 0 && $afterDelete->query('//button[@value="delete"]')->length === 0, 'The deleted draft disappears and a stale selection falls back to the active profile.');

    $kayitoInstallPost = ['csrf_token'=>'fixture-token','server_mode_action'=>'install_kayito_identity','profile_id'=>'kayito97k','revision'=>'fixture-revision'];
    $_SESSION = ['username'=>'owner'];
    $kayitoInstalled = admin_server_mode_submit($kayitoInstallPost);
    smAdminCheck(end(backend()->modes->calls) === ['install_kayito_identity', 'kayito97k'], 'install_kayito_identity action invokes installKayitoGuidFix service method.');
    smAdminCheck(isset($kayitoInstalled['notice']) && strpos($kayitoInstalled['notice'], 'installed successfully') !== false, 'install_kayito_identity returns success notice.');
    smAdminCheck(end(backend()->log->audits)[0] === 'server_mode.install_kayito_identity', 'install_kayito_identity audits owner action.');

    $kayitoRender = smAdminRender('kayito97k');
    $kayitoDom = smAdminDom($kayitoRender);
    smAdminCheck($kayitoDom->query('//div[contains(@class,"server-mode-kayito-guid-banner")]')->length === 1, 'Kayito profile renders dedicated GUID compatibility banner.');
    smAdminCheck($kayitoDom->query('//button[@value="install_kayito_identity"]')->length === 1, 'Kayito GUID banner renders 1-click install button for owner.');

    $detectPost = ['csrf_token'=>'fixture-token', 'server_mode_action'=>'detect', 'profile_id'=>'detected-server', 'profile_name'=>'Detected <img src=x onerror=alert(1)>', 'profile_base'=>'', 'revision'=>'fixture-revision'];
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend();
    $detected = smAdminRoute($detectPost); $detectedDom = smAdminDom($detected);
    smAdminCheck(backend()->modes->calls === [['detect','','fixture-revision']] && backend()->modes->metadataFetchers === 1, 'Routed detection delegates the selected base and revision through the configured metadata fetcher once.');
    smAdminCheck(backend()->modes->live === 'xteam' && $detectedDom->query('//*[@id="server-mode-detection-heading"]')->length === 1, 'Detection displays a preview without a redirect, save or active-profile change.');
    smAdminCheck($detectedDom->query('//table[contains(@class,"server-mode-candidates")]//tbody/tr')->length === 2 && strpos($detected, '2 / 3') !== false, 'Detection reports candidate scores and mapping coverage.');
    smAdminCheck($detectedDom->query('//*[contains(@class,"server-mode-detection-status") and contains(@class,"is-missing")]')->length === 1 && $detectedDom->query('//*[contains(@class,"server-mode-detection-status") and contains(@class,"is-ambiguous")]')->length === 1, 'Missing and ambiguous mappings remain explicit in the detected draft report.');
    smAdminCheck($detectedDom->query('//*[@onerror or @onmouseover] | //img | //script[not(@src)]')->length === 0, 'Candidate names, identity, mappings, alternatives and warnings remain escaped text.');
    smAdminCheck($detectedDom->query('//button[@name="server_mode_action" and @value="activate"]')->length === 0, 'A detection preview never offers legacy activation.');
    smAdminCheck($detectedDom->query('//*[@id="new-server-profile-id" and @value="detected-server"]')->length === 1 && $detectedDom->query('//*[@id="new-server-profile-name"]')->item(0)->getAttribute('value') === $detectPost['profile_name'], 'Detection preserves the proposed draft identity for another detection.');
    smAdminCheck($detectedDom->query('//form//form')->length === 0, 'Detection and save-preview forms are separate native forms.');
    $detectedIds = []; foreach($detectedDom->query('//*[@id]') as $node) { $nodeId = $node->getAttribute('id'); smAdminCheck(!isset($detectedIds[$nodeId]), 'Preview control ID is unique: '.$nodeId); $detectedIds[$nodeId] = true; }
    $savePreview = $detectedDom->query('//form[contains(@class,"server-mode-detection-save")]')->item(0);
    smAdminCheck($detectedDom->query('.//input[starts-with(@name,"mappings[")]', $savePreview)->length === 3 && $detectedDom->query('.//input[@name="csrf_token" and @value="fixture-token"]', $savePreview)->length === 1 && $detectedDom->query('.//input[@name="revision" and @value="fixture-revision"]', $savePreview)->length === 1, 'Save detected draft carries the full flat mapping, CSRF token and reviewed revision.');
    $createDetected = ['server_mode_action'=>'create', 'mappings'=>[]];
    foreach($detectedDom->query('.//input[@name]', $savePreview) as $node) {
        $fieldName = $node->getAttribute('name');
        if(preg_match('/^mappings\[([^\]]+)\]$/D', $fieldName, $mappingMatch)) $createDetected['mappings'][$mappingMatch[1]] = $node->getAttribute('value');
        else $createDetected[$fieldName] = $node->getAttribute('value');
    }
    $_SESSION = ['username'=>'owner']; admin_server_mode_submit($createDetected);
    $savedDetection = end(backend()->modes->calls);
    smAdminCheck($savedDetection[0] === 'save' && $savedDetection[1] === 'detected-server' && $savedDetection[2] === $detectPost['profile_name'] && $savedDetection[3] === 'xteam' && $savedDetection[5] === ['_TBL_MI_'=>'Accounts','_CLMN_USERNM_'=>'login_name','_CLMN_PASSWD_'=>'pass" onmouseover="alert(1)'], 'The rendered save form submits the exact detected identity, base and flat mappings through existing draft creation.');
    smAdminCheck(backend()->modes->live === 'xteam' && strpos(json_encode(backend()->log->audits), 'login_name') === false, 'Saving a detected draft leaves runtime selection unchanged and audit context excludes mapping values.');

    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->ambiguousDetection = true;
    $ambiguous = smAdminRoute($detectPost); $ambiguousDom = smAdminDom($ambiguous);
    smAdminCheck($ambiguousDom->query('//form[contains(@class,"server-mode-detection-save")]')->length === 0 && strpos($ambiguous, 'Choose a base adapter above') !== false, 'Ambiguous adapters cannot be saved through an arbitrary automatic base selection.');
    $explicitDetection = $detectPost; $explicitDetection['profile_base'] = 'igcn';
    $explicit = smAdminRoute($explicitDetection);
    smAdminCheck(end(backend()->modes->calls) === ['detect','igcn','fixture-revision'] && smAdminDom($explicit)->query('//form[contains(@class,"server-mode-detection-save")]//input[@name="profile_base" and @value="igcn"]')->length === 1, 'Explicit adapter selection resolves the draft while preserving the native preview flow.');

    foreach([
        ['profile_id'=>'xteam'], ['profile_id'=>'Bad ID'], ['profile_id'=>str_repeat('a',49)], ['profile_name'=>''], ['profile_name'=>['bad']], ['profile_base'=>'test-draft'], ['profile_base'=>'deployed'], ['profile_base'=>'unknown'], ['revision'=>'stale-revision'],
    ] as $invalidFields) {
        $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); $invalidDetection = array_replace($detectPost, $invalidFields);
        $_SESSION = ['username'=>'owner']; smAdminThrows(static function()use($invalidDetection): void { admin_server_mode_submit($invalidDetection); }, 'Invalid detection identity, base and revision are rejected.');
        smAdminCheck(backend()->modes->metadataFetchers === 0 && backend()->modes->calls === [], 'Rejected detection input never acquires database metadata or changes a draft.');
    }
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); $invalidDetection = $detectPost; $invalidDetection['csrf_token'] = 'bad-token'; smAdminRoute($invalidDetection);
    smAdminCheck(backend()->modes->calls === [] && backend()->modes->metadataFetchers === 0, 'The controller rejects invalid detection CSRF before resolving metadata.');
    smAdminRoute($detectPost, 'moderator');
    smAdminCheck(backend()->modes->calls === [] && backend()->modes->metadataFetchers === 0, 'The controller rejects nonowner detection before resolving metadata.');
    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->databaseFailure = true; $failedDetection = smAdminRoute($detectPost);
    smAdminCheck(strpos($failedDetection, 'Game database metadata is unavailable.') !== false && strpos($failedDetection, 'Reference:') !== false && strpos($failedDetection, 'fixture-secret') === false, 'Detection metadata failures use the established safe referenced error response.');
    smAdminCheck(smAdminDom($failedDetection)->query('//*[@id="new-server-profile-id" and @value="detected-server"]')->length === 1, 'Rejected metadata detection preserves the creator identity for retry.');

    $GLOBALS['smAdminBackend'] = new SmAdminRoutedBackend(); backend()->modes->typedDetection = true;
    $typedHtml = smAdminRoute($detectPost); $typedDom = smAdminDom($typedHtml);
    $typedSelectors = $typedDom->query('//select[@form="server-mode-detection-save" and starts-with(@name,"mappings[")]');
    smAdminCheck($typedSelectors->length === 4 && $typedDom->query('//form[@id="server-mode-detection-save"]//input[starts-with(@name,"mappings[")]')->length === 0, 'Every typed table and column choice is associated with the save form without duplicate hidden mapping names.');
    smAdminCheck($typedDom->query('//select[@name="mappings[_CLMN_USERNM_]" and @form="server-mode-detection-save"]/option[@value="login_name" and @selected]')->length === 1 && $typedDom->query('//select[@name="mappings[_CLMN_USERNM_]"]/option[@value="login_alias" and not(@disabled)]')->length === 1, 'Detected mappings remain selected while compatible alternatives can be chosen natively.');
    smAdminCheck($typedDom->query('//select[@form="server-mode-detection-save"]/option[@disabled]')->length === 3 && $typedDom->query('//select[@name="mappings[_CLMN_PASSWD_]"]/option[@selected and contains(text(),"review required")]')->length === 1, 'Incompatible candidates are disabled and an unresolved current base mapping remains an explicit review-required choice.');
    smAdminCheck(strpos($typedHtml, 'SQL: varchar (length 10)') !== false && strpos($typedHtml, 'meaning needs review') !== false && strpos($typedHtml, 'review every column choice') !== false && $typedDom->query('//*[contains(@class,"server-mode-detection-status") and contains(@class,"is-incompatible")]')->length === 1, 'The preview explains SQL type/size evidence, semantic uncertainty, incompatibility and table-change review.');
    smAdminCheck($typedDom->query('//*[@onerror or @onmouseover] | //img | //script[not(@src)]')->length === 0, 'SQL evidence and option identifiers cannot inject markup or executable attributes.');
    $typedPost = ['server_mode_action'=>'create','mappings'=>[]];
    foreach($typedDom->query('//form[@id="server-mode-detection-save"]//input[@name]') as $node) $typedPost[$node->getAttribute('name')] = $node->getAttribute('value');
    foreach($typedSelectors as $selector) {
        preg_match('/^mappings\[([^\]]+)\]$/D', $selector->getAttribute('name'), $mappingMatch);
        $chosen = $typedDom->query('./option[@selected]', $selector)->item(0);
        $typedPost['mappings'][$mappingMatch[1]] = $chosen->getAttribute('value');
    }
    $typedPost['mappings']['_TBL_MI_'] = 'LegacyAccounts'; $typedPost['mappings']['_CLMN_USERNM_'] = 'login_alias'; $typedPost['mappings']['_CLMN_PASSWD_'] = 'password_text';
    $_SESSION = ['username'=>'owner']; admin_server_mode_submit($typedPost);
    $typedSave = end(backend()->modes->calls);
    smAdminCheck($typedSave[0] === 'save' && $typedSave[5] === ['_TBL_MI_'=>'LegacyAccounts','_CLMN_USERNM_'=>'login_alias','_CLMN_PASSWD_'=>'password_text','_CLMN_EMAIL_'=>'mail_addr'] && backend()->modes->live === 'xteam', 'Native compatible-option selections round-trip through inactive draft creation without changing runtime mappings.');

    $websiteSource = file_get_contents($root.'/admincp/modules/website_settings.php');
    smAdminCheck(strpos($websiteSource, "'server_files'=>") === false && strpos($websiteSource, 'Backend &rsaquo; Server Mode') !== false, 'Website Settings moves game mapping control into Backend Server Mode.');
    echo 'PASS: '.$checks." Server Mode AdminCP checks. No production configuration or game data changed.\n";
} catch(Throwable $error) { fwrite(STDERR, $error->getMessage().PHP_EOL); exit(1); }

<?php
/** Custom WebEngine installation, reconfiguration and filesystem-owned recovery. */
define('access', 'install');
require __DIR__.'/loader.php';
require __DIR__.'/definitions.php';
function setupDetectionType(array $evidence): string
{
    $type = is_string($evidence['data_type'] ?? null) ? $evidence['data_type'] : '';
    if ($type !== '' && is_numeric($evidence['max_length'] ?? null)) $type .= ' (length '.((int)$evidence['max_length'] === -1 ? 'max' : (string)(int)$evidence['max_length']).')';
    return $type;
}
function setupDetectionEvidence(array $evidence): void
{
    $parts = array(); $type = setupDetectionType($evidence);
    if ($type !== '') $parts[] = 'SQL: '.$type;
    if (is_string($evidence['expected_type'] ?? null) && $evidence['expected_type'] !== '') $parts[] = 'Expected: '.$evidence['expected_type'];
    if (isset($evidence['matched'], $evidence['total'])) $parts[] = (int)$evidence['matched'].' / '.(int)$evidence['total'].' fields matched';
    if (isset($evidence['column_count'])) $parts[] = (int)$evidence['column_count'].' database columns';
    if ($parts) echo '<small class="detection-evidence">'.setupEscape(implode(' · ', $parts)).'</small>';
}
function setupDetectionOptions(array $options, string $label): void
{
    if (!$options) return;
    $compatibilities = array('compatible'=>'Compatible storage', 'partial'=>'Partial match', 'incompatible'=>'Incompatible', 'unknown'=>'Compatibility unknown');
    echo '<details class="detection-options"><summary>'.setupEscape($label).' ('.count($options).')</summary><ul>';
    foreach ($options as $option) {
        $compatibility = isset($compatibilities[$option['compatibility'] ?? '']) ? $option['compatibility'] : 'unknown';
        echo '<li><code>'.setupEscape($option['value'] ?? '').'</code> <span class="detection-status '.$compatibility.'">'.$compatibilities[$compatibility].'</span>';
        if (($option['source'] ?? '') === 'type-only') echo '<small>Storage type matches; field meaning needs review.</small>';
        setupDetectionEvidence($option);
        echo '</li>';
    }
    echo '</ul></details>';
}
/** Display metadata only; database names, identifiers and warnings are escaped as text. */
function setupDetectionReport(array $report): void
{
    $labels = array('matched'=>'Detected', 'missing'=>'Missing', 'ambiguous'=>'Ambiguous', 'incompatible'=>'Incompatible');
    echo '<section class="detection-report" aria-labelledby="setup-detection-heading"><h2 id="setup-detection-heading">Database compatibility report</h2><p>'.(!empty($report['ready']) ? 'A compatible mapping is staged for this setup. Configuration is saved only at the final review.' : 'Review the unresolved mappings below. No website schemas or configuration have been written by detection.').'</p>';
    if (!empty($report['base'])) {
        $baseName = $report['base'];
        foreach ($report['candidates'] ?? array() as $candidate) if (($candidate['id'] ?? '') === $report['base']) $baseName = $candidate['name'] ?? $baseName;
        echo '<p><strong>Base adapter:</strong> '.setupEscape($baseName).'</p>';
    }
    if (!empty($report['warnings'])) {
        echo '<ul class="detection-warnings">';
        foreach ($report['warnings'] as $warning) {
            $warning = str_replace(
                array('Correct these mappings in the saved draft before checking the database.', 'Configure other target databases in Connection Settings before detection.'),
                array('Review the selected databases and compatibility options before continuing.', 'Change the target databases in this connection form before detecting again.'),
                $warning
            );
            echo '<li>'.setupEscape($warning).'</li>';
        }
        echo '</ul>';
    }
    echo '<div class="detection-table"><table><caption>Known adapter comparison</caption><thead><tr><th scope="col">Adapter</th><th scope="col">Score</th><th scope="col">Mapping coverage</th></tr></thead><tbody>';
    foreach ($report['candidates'] ?? array() as $candidate) echo '<tr><th scope="row">'.setupEscape($candidate['name'] ?? $candidate['id'] ?? '').'</th><td>'.(int)($candidate['score'] ?? 0).'</td><td>'.(int)($candidate['matched'] ?? 0).' / '.(int)($candidate['total'] ?? 0).'</td></tr>';
    echo '</tbody></table></div>';
    foreach ($report['groups'] ?? array() as $group) {
        $unresolved = ($group['status'] ?? '') !== 'matched';
        foreach ($group['columns'] ?? array() as $column) if (($column['status'] ?? '') !== 'matched') $unresolved = true;
        $status = isset($labels[$group['status'] ?? '']) ? $group['status'] : 'missing';
        echo '<details class="detection-group"'.($unresolved ? ' open' : '').'><summary><span>'.setupEscape($group['label'] ?? '').'<small>'.setupEscape($group['connection'] ?? '').' / <code>'.setupEscape($group['table'] ?? '').'</code></small></span><span class="detection-status '.$status.'">'.$labels[$status].'</span></summary><div class="detection-table-evidence">';
        setupDetectionEvidence((array)($group['evidence'] ?? array()));
        setupDetectionOptions((array)($group['options'] ?? array()), 'Table alternatives');
        echo '</div><div class="detection-columns">';
        foreach ($group['columns'] ?? array() as $column) {
            $columnStatus = isset($labels[$column['status'] ?? '']) ? $column['status'] : 'missing';
            echo '<div><span>'.setupEscape($column['label'] ?? $column['key'] ?? '').'<small>'.setupEscape($column['key'] ?? '').'</small></span><div class="detection-column-evidence"><code>'.setupEscape($column['value'] ?? '').'</code>';
            $evidence = (array)($column['evidence'] ?? array());
            if (is_string($column['expected_type'] ?? null)) $evidence['expected_type'] = $column['expected_type'];
            setupDetectionEvidence($evidence);
            setupDetectionOptions((array)($column['options'] ?? array()), 'Column alternatives');
            echo '</div><span class="detection-status '.$columnStatus.'">'.$labels[$columnStatus].'</span></div>';
        }
        echo '</div></details>';
    }
    echo '</section>';
}
$errorMessage = null; $completed = false; $booted = false; $maintenanceView = false;
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, array('GET','POST'), true)) { http_response_code(405); header('Allow: GET, POST'); throw new RuntimeException('Use GET or POST for setup.'); }
    if ($method === 'POST') {
        setupCsrf(); $action = setupScalar($_POST, 'action');
        if ($action === 'download_ownership') {
            if ($setupAccess->authorized($_SESSION['grant'] ?? null)) throw new RuntimeException('Setup is already authorized.');
            $document = $setupAccess->ownershipDocument($_SESSION['ownership_challenge'] ?? null);
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="'.SetupAccess::OWNERSHIP_FILENAME.'"');
            header('Content-Length: '.strlen($document));
            echo $document; exit;
        }
        if ($action === 'verify_ownership') {
            if ($setupAccess->authorized($_SESSION['grant'] ?? null)) throw new RuntimeException('Setup is already authorized.');
            $grant = $setupAccess->verifyOwnership($_SESSION['ownership_challenge'] ?? null);
            session_regenerate_id(true);
            $_SESSION['grant'] = $grant;
            unset($_SESSION['ownership_challenge'], $_SESSION['wizard']);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            setupRedirect($setupUrl);
        }
        if (!$setupAccess->authorized($_SESSION['grant'] ?? null)) throw new RuntimeException('Verify a new ownership file on this webserver before continuing setup.');
        // The reviewed contract editor carries a contract of its own, and the
        // setup page posts that payload only for that action. Every other form
        // stays small.
        $submissionLimit = $action === 'autodraft' ? 2200000 : 131072;
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $submissionLimit) { http_response_code(413); throw new RuntimeException('Setup submission is too large.'); }
        if (in_array($action, array('schemas','finish','clear_sensitive'), true)) {
            $operationLock = $setupAccess->beginOperation($_SESSION['grant']);
        }
        if ($action === 'lock') {
            $setupAccess->close($_SESSION['grant']); $_SESSION = array(); session_destroy(); setupRedirect($setupUrl);
        }
        if ($action === 'restart') { unset($_SESSION['wizard']); setupRedirect($setupUrl); }
        if ($action === 'clear_sensitive') {
            require_once __DIR__.'/lib/SetupSanitizer.php';
            $maintenanceView = true;
            $confirmation = setupScalar($_POST, 'clear_confirmation');
            if ($confirmation !== 'CLEAR SENSITIVE DATA') throw new InvalidArgumentException('Type CLEAR SENSITIVE DATA to confirm cleanup.');
            $grantHash = $_SESSION['grant']['hash'];
            // Windows cannot delete an open, locked PHP session file.
            $_SESSION = array(); session_write_close();
            (new SetupSanitizer($setupRoot))->clear($confirmation);
            $setupAccess->consumeOperation($operationLock, $grantHash);
            setupRedirect($setupUrl.'?maintenance=cleared');
        }
        if ($action === 'back') {
            $priorStep = (int)($_SESSION['wizard']['step'] ?? 0);
            if ($priorStep < 2 || $priorStep > 6) throw new RuntimeException('This setup step has no previous form.');
            $_SESSION['wizard']['step'] = $priorStep-1; setupRedirect($setupUrl);
        }
    }
    $maintenanceView = isset($_GET['maintenance']);
    if ($setupAccess->authorized($_SESSION['grant'] ?? null) && !$maintenanceView) {
        require_once $setupRoot.'/includes/backend/autoload.php';
        if (is_file($setupRoot.'/includes/config/compatibility.php')) require_once $setupRoot.'/includes/config/compatibility.php';
        $webengine['file_compatibility'] = $webengine['file_compatibility'] ?? array();
        require_once $setupRoot.'/includes/config/webengine.tables.php';
        if (!defined('WEBENGINE_DATABASE_ERRORLOG')) define('WEBENGINE_DATABASE_ERRORLOG', $setupRoot.'/includes/logs/setup-database.log');
        foreach (array('SetupConfig','SetupRuntime','SetupSchema','SetupCurrencies','SetupAccounts','SetupDetection','SetupAutodraft','SetupServerMode') as $class) require_once __DIR__.'/lib/'.$class.'.php';
        $configuration = new SetupConfig($setupRoot);
        $current = $configuration->baseline();
        $profiles = SetupRuntime::profiles($webengine['file_compatibility'], $current);
        $schema = new SetupSchema($setupRoot, SetupRuntime::tableMappings());
        if (!empty($_SESSION['wizard']['mappings'])) $schema = new SetupSchema($setupRoot, $_SESSION['wizard']['mappings'], $_SESSION['wizard']['kayito_snapshot'] ?? null);
        $manifest = $schema->manifest();
        $booted = true;
        if ($method === 'POST') {
            $step = (int)($_SESSION['wizard']['step'] ?? 0);
            if ($action === 'start' && $step === 0) {
                $mode = setupScalar($_POST, 'mode');
                if (!in_array($mode, array('install','reconfigure','recovery'), true)) throw new InvalidArgumentException('Choose a setup mode.');
                if ($mode === 'install' && !empty($current['webengine_cms_installed']) && setupScalar($_POST, 'confirm_fresh') !== '1') throw new RuntimeException('Confirm fresh installation on this installed website. Back up its configuration and databases first.');
                $base = $current ?: $configuration->defaults();
                if ($mode === 'install') unset($base['game_autodraft']);
                $_SESSION['wizard'] = array('step'=>1, 'mode'=>$mode, 'base'=>$base, 'revisions'=>$configuration->revisions(), 'schemas'=>array(), 'currencies'=>array());
                setupRedirect($setupUrl);
            }
            if ($action === 'requirements' && $step === 1) {
                if (in_array(false, setupRequirements($setupRoot), true)) throw new RuntimeException('Resolve the failed server requirements before continuing.');
                $_SESSION['wizard']['step'] = 2; setupRedirect($setupUrl);
            }
            if ($action === 'connections' && $step === 2) {
                $wizard =& $_SESSION['wizard']; $configuration->assertRevisions($wizard['revisions']);
                $previous = $wizard['settings'] ?? $wizard['base'];
                // Older integrations may still submit an explicit deployed profile.
                $mappingMode = !array_key_exists('mapping_mode', $_POST) && array_key_exists('server_files', $_POST) ? 'profile' : setupScalar($_POST, 'mapping_mode', 'detect');
                if (!in_array($mappingMode, array('universal','detect','keep','profile'), true)) throw new InvalidArgumentException('Choose standalone discovery, legacy detection or keep the saved mapping.');
                $patch = SetupRuntime::connectionPatch($_POST, $previous, $profiles, $mappingMode !== 'profile');
                $candidate = array_replace($previous, $patch);
                // Every retry starts from saved mappings; abandoned detections stay unsaved.
                if ($mappingMode !== 'profile') {
                    $candidate['server_files'] = $wizard['base']['server_files'] ?? '';
                    if (array_key_exists('server_modes', $wizard['base'])) $candidate['server_modes'] = $wizard['base']['server_modes'];
                    else unset($candidate['server_modes']);
                }
                $wizard['mapping_mode'] = $mappingMode;
                unset($wizard['detection'], $wizard['detection_base']);
                if ($mappingMode === 'universal') {
                    $behaviorJson = trim(setupScalar($_POST, 'universal_behavior'));
                    try { $behavior = $behaviorJson === '' ? null : json_decode($behaviorJson, true, 64, JSON_THROW_ON_ERROR); }
                    catch (JsonException $error) { throw new DomainException('Supply valid reviewed universal behavior JSON.'); }
                    if ($behavior !== null && (!is_array($behavior) || !is_array($behavior['mappings'] ?? array()))) throw new DomainException('Supply reviewed behavior and mapping overrides.');
                    $connections = SetupRuntime::connections($candidate);
                    $metadata = array();
                    foreach (array('MuOnline','Me_MuOnline') as $logical) $metadata[$logical] = \WebEngine\Backend\Game\ServerModes::readMetadata($connections[$logical]);
                    $creator = new \WebEngine\Backend\Game\UniversalDraftCreator();
                    $report = $behavior === null
                        ? $creator->autoConfigure($metadata, SetupRuntime::effective($candidate), array(), $candidate['game_autodraft']['draft'] ?? $candidate['game_autodraft']['active'] ?? null, array(), array(
                            'mode' => \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE,
                            'evidence' => 'Auto-configured during installation (Unsafe Mode — unreviewed item format and serial allocator accepted by owner).',
                            'enabled' => true,
                            'subsystems' => array('storage' => true, 'economy' => true, 'recipes' => true),
                        ))
                        : $creator->create($metadata, SetupRuntime::effective($candidate), $behavior, $behavior['mappings'] ?? array());
                    if (!$report['complete']) throw new DomainException('Standalone discovery needs correction: '.implode(' ', $report['errors']));
                    $standalone = array_replace($candidate['game_autodraft'] ?? array(), array('draft'=>$report['contract'], 'active'=>$report['contract']));
                    $patch['game_autodraft'] = $standalone; $candidate['game_autodraft'] = $standalone;
                    SetupRuntime::validateStandalone($connections, $candidate);
                } elseif ($mappingMode === 'detect') {
                    $baseHint = trim(setupScalar($_POST, 'detection_base'));
                    if ($baseHint !== '' && !isset($webengine['file_compatibility'][$baseHint])) throw new InvalidArgumentException('Choose an available base adapter or automatic detection.');
                    $wizard['detection_base'] = $baseHint;
                    // Retain the staged connection for correction without echoing credentials.
                    $wizard['patch'] = $patch; $wizard['settings'] = $candidate;
                    $wizard['currencies'] = array(); $wizard['bindings'] = array(); $wizard['schemas'] = array();
                    unset($wizard['mappings'], $wizard['kayito_snapshot'], $wizard['schema_results'], $wizard['task_results'], $wizard['currency_plan'], $wizard['reference_status'], $wizard['currency_selection_submitted']);
                    $connections = SetupRuntime::connections($candidate);
                    $detector = new SetupDetection($setupRoot, $webengine['file_compatibility']);
                    $report = $detector->detect($connections, $candidate, $baseHint);
                    $wizard['detection'] = $report;
                    if (empty($report['ready'])) throw new DomainException(empty($report['base']) ? 'Automatic detection needs a base adapter. Review the comparison, choose the matching adapter in advanced options and detect again.' : 'Some required database mappings could not be detected. Review the report and selected databases before continuing.');
                    $patch = array_replace($patch, $report['patch']);
                    $candidate = array_replace($candidate, $report['patch']);
                } elseif ($mappingMode === 'keep') {
                    SetupAccounts::mappings($setupRoot, $candidate, $webengine['file_compatibility']);
                }
                $mappings = SetupAccounts::mappings($setupRoot, $candidate, $webengine['file_compatibility']);
                $effective=SetupRuntime::effective($candidate);$kayito=SetupAccounts::isKayito($effective);
                if($kayito&&!empty($effective['SQL_USE_2_DB'])&&($effective['SQL_DB_2_NAME']??null)!==$effective['SQL_DB_NAME'])throw new DomainException('Kayito uses account and game tables in the same database. Disable the separate account database or select the same native database for both connections.');
                if ($mappingMode !== 'detect') $connections = SetupRuntime::connections($candidate);
                $accounts = new SetupAccounts($connections['Me_MuOnline'], $mappings, $effective);
                $limitPatch = $accounts->compatiblePasswordLimits($kayito);
                if ($limitPatch) {
                    $candidate = array_replace($candidate, $limitPatch);
                    $patch = array_replace($patch, $limitPatch);
                    $effective = array_replace($effective, $limitPatch);
                    $wizard['password_limit_notice'] = 'The plain-text maximum password length was limited to '.$limitPatch['password_max_len'].' characters to fit the native password column. No database column or stored password was changed.';
                    $accounts = new SetupAccounts($connections['Me_MuOnline'], $mappings, $effective);
                } else unset($wizard['password_limit_notice']);
                if ($mappingMode === 'universal' && $limitPatch) {
                    $candidate['game_autodraft']['draft']['target'] = \WebEngine\Backend\Game\AutoDraftRuntime::target($effective);
                    $candidate['game_autodraft']['active'] = $candidate['game_autodraft']['draft'];
                    $patch['game_autodraft'] = $candidate['game_autodraft'];
                    SetupRuntime::validateStandalone($connections, $candidate);
                }
                $accounts->assertStorage($kayito);
                $kayitoSnapshot=null;
                if($kayito){
                    try{$kayitoSnapshot=\WebEngine\Backend\Game\KayitoInstallerPlan::inspect($connections['Me_MuOnline']->db,$effective['SQL_DB_NAME']);new SetupSchema($setupRoot,array_replace(SetupRuntime::tableMappings(),$mappings),$kayitoSnapshot);}
                    catch(Throwable $error){throw new DomainException('Could not prepare the Kayito website account addon from native schema metadata. Check the selected database, defaults and metadata permissions.');}
                }
                $wizard['patch'] = $patch; $wizard['settings'] = $candidate; $wizard['mappings'] = array_replace(SetupRuntime::tableMappings(), $mappings);
                if($kayitoSnapshot!==null)$wizard['kayito_snapshot']=$kayitoSnapshot;else unset($wizard['kayito_snapshot']);
                $before = SetupRuntime::effective($wizard['base']); $after = SetupRuntime::effective($candidate);
                $wizard['connection_changed'] = false;
                if (($before['game_autodraft']['active']['mappings'] ?? array()) !== ($after['game_autodraft']['active']['mappings'] ?? array())) $wizard['connection_changed'] = true;
                foreach (array('SQL_DB_HOST','SQL_DB_NAME','SQL_DB_2_NAME','SQL_USE_2_DB','SQL_DB_3_NAME','SQL_USE_3_DB','server_files') as $identityKey) if (($before[$identityKey] ?? null) != ($after[$identityKey] ?? null)) $wizard['connection_changed'] = true;
                if (($before['server_modes']['profiles'][$before['server_files'] ?? '']['overrides'] ?? array()) !== ($after['server_modes']['profiles'][$after['server_files'] ?? '']['overrides'] ?? array())) $wizard['connection_changed'] = true;
                // A universal contract belongs to one deployment identity. A contract
                // from another one is dropped here, so the wizard never carries a
                // mapping the staged database cannot answer; the universal draft
                // step stages a new one, and the preserved legacy configuration
                // applies until it does.
                $stagedTarget = \WebEngine\Backend\Game\AutoDraftRuntime::target(SetupRuntime::effective($candidate));
                $staleContract = false;
                foreach (array('draft', 'active') as $contractKey) {
                    $contract = $candidate['game_autodraft'][$contractKey] ?? null;
                    if (is_array($contract) && !hash_equals($stagedTarget, (string)($contract['target'] ?? ''))) { unset($candidate['game_autodraft'][$contractKey]); $staleContract = true; }
                }
                if ($staleContract) {
                    if (empty($candidate['game_autodraft'])) unset($candidate['game_autodraft']);
                    unset($patch['game_autodraft']);
                    $wizard['settings'] = $candidate; $wizard['patch'] = $patch;
                }
                $wizard['currencies'] = array(); $wizard['bindings'] = array(); $wizard['schemas'] = array();
                unset($wizard['schema_results'], $wizard['task_results'], $wizard['currency_plan'], $wizard['reference_status'], $wizard['currency_selection_submitted']);
                $wizard['step'] = 3; setupRedirect($setupUrl);
            }
            if ($action === 'autodraft' && $step === 4) {
                $wizard =& $_SESSION['wizard'];
                $wizard = SetupAutodraft::submit($_POST, $wizard, $webengine['file_compatibility'], $setupRoot, SetupRuntime::connections($wizard['settings']));
                $wizard['step'] = 4; setupRedirect($setupUrl);
            }
            if ($action === 'autodraft_continue' && $step >= 3) {
                // The universal draft step is a review step: it may be
                // continued from any point after the schemas, so a setup that
                // never touches the contract still reaches the currencies.
                $_SESSION['wizard']['step'] = 5; setupRedirect($setupUrl);
            }
            if ($action === 'schemas' && $step === 3) {
                $wizard =& $_SESSION['wizard']; $configuration->assertRevisions($wizard['revisions']);
                $ids = $_POST['schemas'] ?? array();
                if (!is_array($ids)) throw new InvalidArgumentException('Invalid schema selection.');
                foreach ($ids as $id) if (!is_string($id) || !isset($manifest[$id])) throw new InvalidArgumentException('Unknown website schema.');
                $connections = SetupRuntime::connections($wizard['settings']);
                SetupRuntime::validateStandalone($connections, $wizard['settings']);
                if (($wizard['mapping_mode'] ?? '') === 'detect') (new SetupDetection($setupRoot, $webengine['file_compatibility']))->validate($connections, $wizard['settings'], !empty($wizard['detection']['pending_account_addon']));
                $wizard['schemas'] = array_values(array_unique($ids));
                if (isset($_POST['recreate'])) {
                    try { $wizard['schema_results'] = $schema->recreate($connections, setupScalar($_POST, 'recreate_confirmation')); }
                    catch (Throwable $recreateError) {
                        if ($recreateError instanceof SetupSchemaException) throw $recreateError;
                        throw new RuntimeException('Website recreation failed and was rolled back. Check SQL permissions, native requirements and external foreign keys.');
                    }
                    $ids = array_keys($wizard['schema_results']);
                    $wizard['schemas'] = $ids;
                } else $wizard['schema_results'] = $ids ? $schema->apply($connections, $ids) : array();
                foreach ($wizard['schema_results'] as $result) if (empty($result['success'])) throw new RuntimeException('A website schema could not be installed. Review the results below; successful additions are retained and can be safely retried.');
                if(SetupAccounts::isKayito($wizard['settings']))(new SetupAccounts($connections['Me_MuOnline'],$wizard['mappings'],SetupRuntime::effective($wizard['settings'])))->assertStorage();
                if (($wizard['mapping_mode'] ?? '') === 'detect') (new SetupDetection($setupRoot, $webengine['file_compatibility']))->validate($connections, $wizard['settings']);
                $wizard['task_results'] = isset($_POST['tasks']) ? $schema->seedTasks($connections, $ids) : array();
                foreach ($wizard['task_results'] as $result) if (empty($result['success'])) throw new RuntimeException('A task could not be registered. Review the results and retry.');
                $wizard['step'] = 4; setupRedirect($setupUrl);
            }
            if ($action === 'currencies' && $step === 5) {
                $wizard =& $_SESSION['wizard']; $connections = SetupRuntime::connections($wizard['settings']);
                SetupRuntime::validateStandalone($connections, $wizard['settings']);
                if (($wizard['mapping_mode'] ?? '') === 'detect') (new SetupDetection($setupRoot, $webengine['file_compatibility']))->validate($connections, $wizard['settings']);
                $currencies = new SetupCurrencies($connections['ZendaWeb'] ?? $connections['Me_MuOnline'], SetupRuntime::effective($wizard['settings']), $configuration->read('vipshop'), $configuration->read('voteshop'), $wizard['mappings']);
                $selected = array(); $raw = $_POST['currency'] ?? array();
                if (!is_array($raw)) throw new InvalidArgumentException('Invalid currency selection.');
                foreach ($raw as $key=>$row) {
                    if (!is_array($row)) throw new InvalidArgumentException('Invalid currency mapping.');
                    if (!isset($row['selected'])) continue;
                    $selected[$key] = array();
                    foreach (array('config_title','config_database','config_table','config_credits_col','config_user_col','config_user_col_id','existing_id') as $field) $selected[$key][$field] = setupScalar($row, $field);
                    if (isset($row['separate'])) unset($selected[$key]['existing_id']);
                    foreach (array('config_checkonline','config_display') as $field) $selected[$key][$field] = isset($row[$field]) ? 1 : 0;
                }
                $wizard['currencies'] = $selected;
                $wizard['currency_selection_submitted'] = true;
                $plan = $currencies->plan($selected);
                $wizard['currency_plan'] = $plan;
                $rawBindings = $_POST['bindings'] ?? array();
                if (!is_array($rawBindings)) throw new InvalidArgumentException('Invalid future currency bindings.');
                $wizard['bindings'] = $currencies->validateBindings($selected, $rawBindings);
                $wizard['reference_status'] = $currencies->referenceStatus();
                $wizard['step'] = 6; setupRedirect($setupUrl);
            }
            if ($action === 'finish' && $step === 6) {
                $wizard =& $_SESSION['wizard'];
                if (!isset($_POST['confirm'])) throw new RuntimeException('Confirm the reviewed configuration to finish.');
                if (!empty($wizard['connection_changed']) && !isset($_POST['currency_review'])) throw new RuntimeException('Review saved currency references for the changed database or profile before finishing.');
                $configuration->assertRevisions($wizard['revisions']);
                $connections = SetupRuntime::connections($wizard['settings']);
                SetupRuntime::validateStandalone($connections, $wizard['settings']);
                if (($wizard['mapping_mode'] ?? '') === 'detect') (new SetupDetection($setupRoot, $webengine['file_compatibility']))->validate($connections, $wizard['settings']);
                $accounts = new SetupAccounts($connections['Me_MuOnline'], $wizard['mappings'], SetupRuntime::effective($wizard['settings']));
                $accounts->assertStorage();
                $username = trim(setupScalar($_POST, 'admin')); $newPassword = setupScalar($_POST, 'password'); $confirmPassword = setupScalar($_POST, 'password_confirm');
                $email = trim(setupScalar($_POST, 'email', ''));
                $createAccount = !empty($_POST['create_account']);
                if ($createAccount && !$accounts->exists($username)) {
                    if ($newPassword === '') throw new RuntimeException('Enter a password to create the administrator account.');
                    $account = $accounts->create($username, $newPassword, $confirmPassword, $email !== '' ? $email : null);
                    $newPassword = '';
                } else {
                    $account = $accounts->find($username);
                    if (!empty($account['blocked'])) throw new RuntimeException('This account is blocked. Select an active administrator account.');
                    if ($newPassword !== '' || $confirmPassword !== '') $accounts->validatePassword($newPassword, $confirmPassword);
                    if ($newPassword !== '' && !empty($account['online'])) throw new RuntimeException('Log this account out of the game before resetting its password.');
                }
                $currencies = new SetupCurrencies($connections['ZendaWeb'] ?? $connections['Me_MuOnline'], SetupRuntime::effective($wizard['settings']), $configuration->read('vipshop'), $configuration->read('voteshop'), $wizard['mappings']);
                $bindings = $currencies->validateBindings($wizard['currencies'], $wizard['bindings'] ?? array());
                $protectedReferences = array();
                foreach (array_merge($wizard['reference_status'] ?? array(), $currencies->referenceStatus()) as $reference) {
                    $chosen = $reference['scope'] === 'points' ? ($bindings['points'] ?? '') : ($bindings[$reference['scope']][$reference['index']] ?? '');
                    // Unselected currencies stay optional. Registration skips missing
                    // saved IDs automatically, including when finishing in maintenance.
                    if ($chosen === '' && empty($reference['resolved_reference']) && preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference['current_reference'])) $protectedReferences[$reference['current_reference']] = $reference['title'];
                }
                $adminEntries = $wizard['base']['admins'] ?? array();
                if (!is_array($adminEntries)) throw new RuntimeException('The saved administrator configuration is invalid. Restore it before using setup.');
                foreach (array_keys($adminEntries) as $name) if (strcasecmp((string)$name, $account['username']) === 0) unset($adminEntries[$name]);
                $adminEntries[$account['username']] = 100;
                $webPatch = array_replace($wizard['base'], $wizard['patch'], array('admins'=>$adminEntries, 'webengine_cms_installed'=>true, 'system_active'=>isset($_POST['system_active'])));
                foreach (array('server_name','website_title') as $key) {
                    $value = trim(setupScalar($_POST, $key, $wizard['base'][$key] ?? ''));
                    if ($value === '' || strlen($value) > 120 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Enter a website title and server name up to 120 characters.');
                    $webPatch[$key] = $value;
                }
                $registered = $wizard['currencies'] ? $currencies->register($wizard['currencies'], $protectedReferences) : array('references'=>array(), 'created'=>array(), 'preserved'=>array());
                $patches = $wizard['currencies'] ? $currencies->configurationPatches($registered, $bindings) : array();
                $patches['webengine'] = $webPatch;
                foreach ($patches as $name=>$patch) if (!$patch) unset($patches[$name]);
                $backup = $configuration->save($patches, $wizard['revisions']);
                // Record new revisions before a possible password failure so a safe retry remains possible.
                $wizard['revisions'] = $configuration->revisions();
                $wizard['base'] = $configuration->read('webengine');
                $wizard['saved'] = true;
                if ($newPassword !== '') $accounts->resetPassword($account['username'], $newPassword, $confirmPassword);
                require_once $setupRoot.'/includes/setup-maintenance.php';
                SetupMaintenance::disable($setupRoot);
                $setupAccess->consumeOperation($operationLock, $_SESSION['grant']['hash']);
                $_SESSION = array(); session_destroy(); $completed = true;
            } elseif (!in_array($action, array('start','requirements','connections','autodraft','autodraft_continue','schemas','currencies','finish'), true)) throw new InvalidArgumentException('Unknown setup action.');
            elseif (!$completed) throw new RuntimeException('This step changed or expired. Reload setup and use the current form.');
        }
    }
} catch (Throwable $error) {
    $errorMessage = $error instanceof RuntimeException || $error instanceof InvalidArgumentException || $error instanceof DomainException ? $error->getMessage() : 'Setup could not complete this operation: '.$error->getMessage();
}
if (isset($operationLock) && is_resource($operationLock)) { flock($operationLock, LOCK_UN); fclose($operationLock); }
$unlocked = !$completed && $setupAccess->authorized($_SESSION['grant'] ?? null);
$wizard = $_SESSION['wizard'] ?? array(); $step = (int)($wizard['step'] ?? 0);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OmniDragon CMS setup & recovery</title><link rel="stylesheet" href="assets/setup.css"></head>
<body><div class="shell"><header><a class="brand" href="<?= setupEscape($setupUrl) ?>">OmniDragon <span>CMS</span></a><p>Custom website installation & administrator recovery</p></header>
<?php if ($unlocked): ?><nav aria-label="Setup progress"><?php foreach ($setupSteps as $number=>$label): ?><span class="<?= $number === $step ? 'active' : ($number < $step ? 'done' : '') ?>"><b><?= $number+1 ?></b><?= setupEscape($label) ?></span><?php endforeach; ?></nav><?php endif; ?>
<main><?php if ($unlocked): ?><section class="notice" aria-labelledby="maintenance-action-heading"><h2 id="maintenance-action-heading">Clear sensitive data &amp; lock website in maintenance mode</h2><p>No working database connection is required. Use this action even if setup reports a connection or configuration error.</p><a class="button" href="<?= setupEscape($setupUrl.'?maintenance=1') ?>">Open sensitive-data cleanup &amp; maintenance</a></section><?php endif; ?>
<?php if ($errorMessage): ?><div class="notice error" role="alert"><?= setupEscape($errorMessage) ?></div><?php endif; ?>
<?php if (!empty($wizard['password_limit_notice'])): ?><div class="notice"><?= setupEscape($wizard['password_limit_notice']) ?></div><?php endif; ?>
<?php if (file_exists($setupRoot.'/includes/config/setup-maintenance.lock')): ?><div class="notice success">The website is locked in maintenance mode before database startup. Complete setup to remove this lock.</div><?php endif; ?>
<?php if ($completed): ?>
<p class="eyebrow">Setup complete</p><h1>Access restored. Setup locked.</h1><p>Your configuration is saved with a private backup under <code>includes/config/setup-backups/</code>. Sign in with the selected MU account to open AdminCP.</p><p>The current automatic tasks are registered and enabled, so the scheduler starts working with the website. Existing task intervals, last-run values and checksums are preserved.</p><a class="button" href="<?= setupEscape($websiteUrl) ?>">Open website</a>
<?php elseif (!$unlocked): ?>
<p class="eyebrow">Authorized access</p><h1>Setup & recovery</h1><p>Install this custom website, reconfigure its connections and currencies, or recover full administrator access. To clear sensitive configuration and lock the website in maintenance mode, verify ownership below first. No database connection is required for cleanup.</p>
<h2>Verify webserver ownership</h2><ol><li>Download this browser session’s ownership file.</li><li>Using SFTP, your hosting file manager, or local filesystem access, upload it unchanged to <code>includes/config/setup-ownership.txt</code> inside this website. Replace an older file with the same name. Do not upload it through this page.</li><li>Return to this tab and choose Verify ownership.</li></ol>
<?php setupForm('download_ownership'); ?><button>Download setup-ownership.txt</button></form>
<?php setupForm('verify_ownership'); ?><button>Verify ownership &amp; continue</button></form>
<p class="muted">No setup password is required. The file contains a random 256-bit challenge, valid for 15 minutes and only for this browser session. Reloading this locked page creates a different challenge with the same filename. Verification removes the uploaded file. Active setup sessions continue without another upload and close after 30 minutes of inactivity. Locking or completing setup requires a new file next time. Use HTTPS for remote setup. Never upload a file supplied by someone else.</p>
<?php elseif ($maintenanceView): ?>
<h1>Clear sensitive data &amp; lock website in maintenance mode</h1><p>This action does not load website configuration or connect to SQL. It resets VIP Shop, Vote Shop and Commerce settings, clears credential-like fields in JSON configuration/default files, removes private credentials, setup backups and setup sessions, and locks the website before database startup. A fresh ownership verification is required afterward.</p><p>It does not erase SQL player passwords/data, environment variables, XML/PHP settings, logs, unrelated backups or provider data. This is irreversible; a filesystem failure can leave cleanup partially completed, with the website still locked in maintenance mode.</p>
<?php setupForm('clear_sensitive'); setupInput('Type CLEAR SENSITIVE DATA','clear_confirmation','','text','',true); ?><button>Clear sensitive data &amp; lock website</button></form><p><a href="<?= setupEscape($setupUrl) ?>">Return to setup without clearing data</a></p>
<?php elseif (!$booted): ?>
<h1>Setup files need attention</h1><p>Resolve the configuration error above on the server, then reload this page. Existing settings have not been replaced.</p>
<?php elseif ($step === 0): ?>
<p class="eyebrow">Reusable setup</p><h1>Choose what to configure</h1><p>Existing custom settings, administrator entries, currency IDs and website data are retained. Each database change requires a submitted form.</p>
<?php setupForm('start'); setupSelect('Setup mode','mode',array('install'=>'Fresh installation / complete website schemas','reconfigure'=>'Reconfigure connections and currencies','recovery'=>'Recover administrator access'),!empty($current['webengine_cms_installed']) ? 'recovery' : 'install'); if (!empty($current['webengine_cms_installed'])) setupCheck('I have backed up this installed website and confirm running fresh installation. Existing settings and data are retained; this is not a database wipe.', 'confirm_fresh'); ?><button>Start setup</button></form>
<?php elseif ($step === 1): ?>
<p class="eyebrow">Environment</p><h1>Server requirements</h1><div class="checks"><?php foreach (setupRequirements($setupRoot) as $label=>$passed): ?><div><span><?= setupEscape($label) ?></span><strong class="<?= $passed ? 'ok' : 'bad' ?>"><?= $passed ? 'Ready' : 'Fix required' ?></strong></div><?php endforeach; ?></div><p class="muted">The access rule is checked locally. For Apache, keep AllowOverride enabled; for IIS or nginx, configure equivalent private-directory protection. No website pages or scheduled tasks are run by setup.</p><?php setupForm('requirements'); ?><button>Continue</button></form>
<?php foreach (SetupReadiness::warnings($_SERVER, ['upload_max_filesize'=>ini_get('upload_max_filesize'), 'post_max_size'=>ini_get('post_max_size')], session_status() === PHP_SESSION_ACTIVE, extension_loaded('gd')) as $warning): ?><p class="muted"><strong>Deployment warning:</strong> <?= setupEscape($warning) ?></p><?php endforeach; ?>
<?php elseif ($step === 2): $base = SetupRuntime::effective($wizard['settings'] ?? $wizard['base']); ?>
<p class="eyebrow">Game server compatibility</p><h1>Connect & automatically configure</h1><p>Enter the game and account databases. Setup detects their tables and columns and prepares a compatible mapping. It reads schema metadata from these connections only.</p><p class="muted">Blank password and salt fields retain the saved values. Environment-managed fields take precedence. Detection does not change game data or save website configuration.</p>
<?php if (!empty($wizard['detection'])) setupDetectionReport($wizard['detection']); ?>
<?php setupForm('connections'); setupSelect('Configuration source','mapping_mode',array('universal'=>'Easy Setup / AutoConfigure (no server profile)','keep'=>'Keep saved configuration','detect'=>'Legacy adapter discovery (migration only)'),$wizard['mapping_mode'] ?? 'universal'); ?><p class="muted">AutoConfigure detects tables, columns, character slots and supported features without a profile selection. Password settings remain explicit below. Item writes and legacy mutations are not auto-approved.</p><details><summary>Advanced: reviewed behavior JSON (optional)</summary><label for="universal-behavior">Leave blank for AutoConfigure</label><textarea id="universal-behavior" name="universal_behavior" rows="16"><?= setupEscape(isset($_POST['universal_behavior']) && is_string($_POST['universal_behavior']) ? $_POST['universal_behavior'] : '') ?></textarea><p class="muted">Optional complete behavior and mapping corrections override Easy Setup. No base profile is selected or inferred. Setup checks the contract before schema/account operations and final save.</p></details><div class="grid"><?php
setupInput('SQL host / instance','SQL_DB_HOST',$base['SQL_DB_HOST'] ?? '','text','',true);
setupInput('SQL port','SQL_DB_PORT',$base['SQL_DB_PORT'] ?? '1433','number','ODBC uses the host/instance accepted by the existing SQL Server driver.');
setupInput('SQL username','SQL_DB_USER',$base['SQL_DB_USER'] ?? '','text','',true);
setupInput('SQL password','SQL_DB_PASS','','password','Leave blank to retain the saved password.');
setupInput('1. Game database (Required)','SQL_DB_NAME',$base['SQL_DB_NAME'] ?? 'MuOnline','text','Characters and native game data.',true);
setupInput('2. Account database (Optional)','SQL_DB_2_NAME',$base['SQL_DB_2_NAME'] ?? 'Me_MuOnline','text','MU account database (MEMB_INFO). If disabled, accounts reside in the Game DB.');
setupInput('3. ZendaWeb database (Exclusive)','SQL_DB_3_NAME',$base['SQL_DB_3_NAME'] ?? 'ZendaWeb','text','Exclusive database for website tables, news, logs, and credits.');
setupSelect('PDO driver','SQL_PDO_DRIVER',array('3'=>'ODBC (Windows)','2'=>'SQLSRV (Windows)','1'=>'DBLIB (Linux)'),$base['SQL_PDO_DRIVER'] ?? '3');
?></div><?php setupCheck('Use a separate account database (2-DB setup)','SQL_USE_2_DB',!empty($base['SQL_USE_2_DB'])); setupCheck('Use an exclusive ZendaWeb database (3-DB setup)','SQL_USE_3_DB',!empty($base['SQL_USE_3_DB'])); ?><details class="setup-advanced"<?= !empty($wizard['detection']) && empty($wizard['detection']['ready']) ? ' open' : '' ?>><summary>Advanced compatibility & account options</summary><p class="muted">Automatic detection matches schema names. Password formats, item binaries, character classes and game rules follow the base adapter and still need review.</p><div class="grid"><?php
$baseOptions = array(''=>'Auto-detect compatible adapter');
foreach ($webengine['file_compatibility'] as $profileId=>$profileInfo) $baseOptions[$profileId] = $profileInfo['name'];
setupSelect('Base adapter (optional)','detection_base',$baseOptions,$wizard['detection_base'] ?? '');
?></div><p class="muted">Keeping saved mappings retains the committed compatibility settings. New connections must still match those tables and account formats.</p><div class="grid"><?php
setupSelect('Game password format','SQL_PASSWORD_ENCRYPTION',array('none'=>'Plain text / none','wzmd5'=>'Webzen MD5 (dbo.fn_md5)','phpmd5'=>'PHP MD5 (32-character hex)','sha256'=>'Salted SHA256 (binary)'),$base['SQL_PASSWORD_ENCRYPTION'] ?? (!empty($base['SQL_ENABLE_MD5']) ? 'wzmd5' : 'none'));
setupInput('Game SHA256 salt','SQL_SHA256_SALT','','password','Must match the game DataServer. Leave blank to retain the saved salt.');
setupInput('Minimum username length','username_min_len',$base['username_min_len'] ?? 4,'number');
setupInput('Maximum username length','username_max_len',$base['username_max_len'] ?? 10,'number','Must fit the native account and online-status columns.');
setupInput('Minimum password length','password_min_len',$base['password_min_len'] ?? 4,'number');
setupInput('Maximum password length','password_max_len',$base['password_max_len'] ?? 10,'number','Plain-text passwords must fit the native password column.');
?></div><p class="muted">Selecting a password format changes how this website reads credentials; it does not convert stored passwords. Choose the game server's actual format.</p></details><?php foreach (SetupRuntime::ENV_KEYS as $key) if (getenv('WEBENGINE_'.$key) !== false) echo '<p class="muted">'.setupEscape($key).' is managed by the server environment.</p>'; ?><button>Test connections, auto-configure & continue</button></form>
<?php elseif ($step === 4): ?>
<p class="eyebrow">Universal contract</p><h1>Universal draft</h1><p>Configure SQL mappings, logical connections, game behavior, capabilities, limits, Gens semantics and class/map content without selecting a server profile. Password settings remain in the connection step; item codecs must be explicitly reviewed.</p>
<?php
try {
    SetupAutodraft::render($wizard, is_array($wizard['settings'] ?? null) ? $wizard['settings'] : $current, $setupRoot);
} catch (Throwable $autodraftError) {
    echo '<div class="notice error">'.setupEscape($autodraftError->getMessage()).'</div>';
}
?>
<?php elseif ($step === 3): ?>
<p class="eyebrow">Additive database setup</p><h1>Website schemas & tasks</h1><p>Select the schemas to apply now. Existing tables, balances and history remain in place. Dependencies are included automatically. Recovery can continue with every box unchecked when required account objects already exist.</p>
<?php if (!empty($wizard['detection'])): ?><details class="setup-advanced"><summary>Automatically configured compatibility</summary><?php setupDetectionReport($wizard['detection']); ?></details><?php endif; ?>
<?php if(isset($manifest['kayito-accounts'])): ?><p class="notice">Kayito's website account addon creates only WEBENGINE objects in this native database. Its account view supplies website IDs; native table definitions remain unchanged. Install this addon before continuing if it is not already present.</p><?php endif; ?>
<?php foreach (array_merge($wizard['schema_results'] ?? array(), $wizard['task_results'] ?? array()) as $result): ?><div class="notice <?= empty($result['success']) ? 'error' : 'success' ?>"><?= setupEscape(($result['title'] ?? $result['id'] ?? 'Schema').': '.($result['message'] ?? $result['status'] ?? '')) ?></div><?php endforeach; ?>
<?php setupForm('schemas'); ?><div class="schema-list"><?php foreach ($manifest as $id=>$row): $targetBadge = $row['connection'] === 'ZendaWeb' ? 'ZendaWeb DB (Exclusive)' : ($row['connection'] === 'MuOnline' ? 'Game DB (MuOnline)' : 'Account DB (Me_MuOnline)'); ?><article><?php setupCheck($row['title'].' · '.$targetBadge,'schemas[]',in_array($id,$wizard['schemas'],true) || ($wizard['mode'] === 'install' && !isset($wizard['schema_results'])),$id); ?><small><?= setupEscape($row['description']) ?></small></article><?php endforeach; ?></div>
<?php setupCheck('Register the current automatic tasks and enable them (tasks already registered are enabled too)','tasks',$wizard['mode'] === 'install'); ?><details><summary>Destructive: recreate all website tables</summary><p>Deletes all records in the installer-owned website tables, including payment history, balances, orders and audit ledgers. All website schema groups are rebuilt, regardless of the selection above. Native game/account tables are never dropped. Take an independent SQL backup first. External foreign keys block recreation; the transaction rolls back on failure.</p><?php setupCheck('Recreate ALL installer-owned website tables','recreate'); setupInput('Type RECREATE WEBSITE TABLES','recreate_confirmation'); ?></details><p class="muted">Game currency columns are never added to native tables. The reviewed schemas come from dev/sql and are bundled with this installer.</p><button>Apply selected schemas & continue</button></form>
<?php elseif ($step === 5): ?>
<p class="eyebrow">Currency preconfiguration</p><h1>Map website currencies</h1><p>Presets are checked against database metadata. Edit a preset to use your actual columns, or leave it unchecked. Existing matching definitions keep their IDs, labels, display and offline settings.</p>
<?php
try {
    $connections = SetupRuntime::connections($wizard['settings']);
    $currencyDb = $connections['ZendaWeb'] ?? $connections['Me_MuOnline'];
    $currencyHelper = new SetupCurrencies($currencyDb, SetupRuntime::effective($wizard['settings']), $configuration->read('vipshop'), $configuration->read('voteshop'), $wizard['mappings']);
    $suggestions = $currencyHelper->suggestions();
    $referenceStatus = $currencyHelper->referenceStatus();
    setupForm('currencies');
    foreach ($suggestions as $key=>$suggestion) {
        $row = $wizard['currencies'][$key] ?? $suggestion; $prefix = 'currency['.$key.']';
        echo '<fieldset><legend>'.setupEscape(array('wcoinc'=>'WCoin / WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud','points'=>'Community Points')[$key]).'</legend>';
        $included = !empty($wizard['currency_selection_submitted']) || isset($wizard['currency_plan']) ? isset($wizard['currencies'][$key]) : (!empty($suggestion['valid']) && $wizard['mode'] !== 'recovery');
        setupCheck('Include this currency',$prefix.'[selected]',$included);
        echo '<p class="muted">'.setupEscape(!empty($suggestion['existing_id']) ? 'Existing currency: '.$suggestion['reference'] : (!empty($suggestion['valid']) ? 'Compatible columns detected.' : 'Manual configuration needed.')).' '.setupEscape($suggestion['reason'] ?? '').'</p><div class="grid">';
        setupInput('Display name',$prefix.'[config_title]',$row['config_title']);
        setupSelect('Database',$prefix.'[config_database]',array('MuOnline'=>'Game database','Me_MuOnline'=>'Account database','ZendaWeb'=>'ZendaWeb database'),$row['config_database']);
        setupInput('Balance table',$prefix.'[config_table]',$row['config_table']);
        setupInput('Balance column',$prefix.'[config_credits_col]',$row['config_credits_col']);
        setupInput('Owner column',$prefix.'[config_user_col]',$row['config_user_col']);
        setupSelect('Owner identifier',$prefix.'[config_user_col_id]',array('username'=>'Account username','userid'=>'Numeric member ID','email'=>'Account email','character'=>'Character name'),$row['config_user_col_id']);
        echo '</div>'; setupCheck('Require account offline',$prefix.'[config_checkonline]',!empty($row['config_checkonline'])); setupCheck('Display in account wallet',$prefix.'[config_display]',!empty($row['config_display']));
        echo '<input type="hidden" name="'.setupEscape($prefix.'[existing_id]').'" value="'.setupEscape($row['existing_id'] ?? $suggestion['existing_id'] ?? '').'">';
        if (!empty($suggestion['existing_id'])) setupCheck('Create a separate definition if this destination changes',$prefix.'[separate]',isset($wizard['currencies'][$key]) && empty($wizard['currencies'][$key]['existing_id']));
        echo '</fieldset>';
    }
    if ($referenceStatus) {
        echo '<h2>Future store & reward bindings</h2><p class="muted">Choose a selected preset to replace a saved package or points binding. Prices and amounts remain unchanged. Leaving a binding as saved keeps it. Historical purchases and rewards retain their destinations.</p>';
        if (!empty($wizard['connection_changed'])) echo '<div class="notice">The database or server profile changed. An old credit ID can mean a different balance in the new database. Review these bindings and other module currency selections before enabling purchases or rewards.</div>';
        $bindingOptions = array(''=>'Keep saved binding', 'wcoinc'=>'Selected WCoin / WCoinC', 'wcoinp'=>'Selected WCoinP', 'goblinpoint'=>'Selected GoblinPoint', 'ruud'=>'Selected Ruud', 'points'=>'Selected Community Points');
        foreach ($referenceStatus as $status) {
            $scope = $status['scope']; $index = $status['index'];
            $field = $scope === 'points' ? 'bindings[points]' : 'bindings['.$scope.']['.$index.']';
            $selectedBinding = $scope === 'points' ? ($wizard['bindings']['points'] ?? '') : ($wizard['bindings'][$scope][$index] ?? '');
            setupSelect($status['title'].' · '.($status['current_reference'] ?: 'unset'), $field, $bindingOptions, $selectedBinding);
            if (!empty($status['mapping'])) echo '<p class="muted">'.setupEscape('Current destination: '.$status['mapping']['config_database'].'.'.$status['mapping']['config_table'].'.'.$status['mapping']['config_credits_col']).'</p>';
            echo '<p class="muted">'.setupEscape($status['reason'] ?? '').'</p>';
        }
    }
    echo '<p class="muted">Character Ruud can be mapped when available; account-only stores and Community Rewards cannot spend character balances. Vote Point uses the existing Community Rewards points ledger when that schema is selected.</p><button>Validate currencies & review</button></form>';
} catch (Throwable $currencyError) { echo '<div class="notice error">'.setupEscape($currencyError instanceof RuntimeException || $currencyError instanceof DomainException ? $currencyError->getMessage() : 'Cannot inspect currency metadata.').'</div>'; }
?>
<?php elseif ($step === 6): ?>
<?php
$mappingLabel = !empty($wizard['settings']['game_autodraft']['active'])
    ? 'Omniversal SDK AutoConfigure (' . ($wizard['settings']['game_autodraft']['active']['adapter']['name'] ?? 'Universal Draft') . ')'
    : ($wizard['settings']['server_modes']['profiles'][$wizard['settings']['server_files']]['name'] ?? $profiles[$wizard['settings']['server_files']] ?? $wizard['settings']['server_files'] ?? 'Universal');
?>
<p class="eyebrow">Finish setup</p><h1>Review & recover administrator access</h1><div class="review"><p><strong>Mode:</strong> <?= setupEscape($wizard['mode']) ?></p><p><strong>Database mapping:</strong> <?= setupEscape($mappingLabel) ?></p><p><strong>Databases:</strong> <?= setupEscape($wizard['settings']['SQL_DB_NAME']) ?><?= !empty($wizard['settings']['SQL_USE_2_DB']) ? ' / '.setupEscape($wizard['settings']['SQL_DB_2_NAME']) : ' (shared game/account)' ?><?= !empty($wizard['settings']['SQL_USE_3_DB']) ? ' / '.setupEscape($wizard['settings']['SQL_DB_3_NAME']).' (exclusive website)' : '' ?></p><p><strong>Schemas applied:</strong> <?= count($wizard['schema_results'] ?? array()) ?> groups</p>
<?php foreach (($wizard['currency_plan']['entries'] ?? array()) as $entry): $row = $entry['configuration']; ?><p><strong><?= setupEscape($row['config_title']) ?>:</strong> <?= setupEscape($row['config_database'].'.'.$row['config_table'].'.'.$row['config_credits_col']) ?> · <?= setupEscape($entry['operation'] === 'preserve' ? 'keep '.$entry['reference'] : 'create mapping') ?></p><?php endforeach; ?>
<?php foreach (($wizard['reference_status'] ?? array()) as $status): $binding = $status['scope'] === 'points' ? ($wizard['bindings']['points'] ?? '') : ($wizard['bindings'][$status['scope']][$status['index']] ?? ''); ?><p><strong><?= setupEscape($status['title']) ?>:</strong> <?= setupEscape($binding !== '' ? 'bind to selected '.$binding : 'keep '.($status['current_reference'] ?: 'default')) ?></p><?php endforeach; ?></div>
<?php if (!empty($wizard['saved'])): ?><div class="notice">Configuration was saved. A later operation failed. Retrying preserves the saved settings and existing currency definitions.</div><?php endif; ?>
<?php setupForm('finish'); ?><div class="grid"><?php
setupInput('Server name','server_name',$wizard['base']['server_name'] ?? 'MuOnline','text','',true);
setupInput('Website title','website_title',$wizard['base']['website_title'] ?? 'OmniDragon CMS','text','',true);
setupInput('Administrator MU account','admin',is_string($_POST['admin'] ?? null) ? $_POST['admin'] : '','text','An existing or newly created game account will receive full Owner access (level 100). Existing administrators are retained.',true);
setupInput('Account email (optional)','email',is_string($_POST['email'] ?? null) ? $_POST['email'] : '','email','Optional email address used when creating a new account.');
setupInput('Account password','password','','password','Required if creating an account. Leave blank to keep existing password, or enter new password to reset it.');
setupInput('Confirm password','password_confirm','','password','Password uses the selected game password format.');
?></div><?php setupCheck('Create account if it does not exist in the game database','create_account',!empty($_POST['create_account'])); ?><?php setupCheck('Enable the website (turn off maintenance mode)','system_active',!empty($wizard['base']['system_active'])); ?><p class="muted">Setup verifies existing accounts or creates a new administrator account when requested. Bans are never removed automatically. Configuration is backed up before replacement. New currency mappings do not move or change balances.</p><?php if (!empty($wizard['connection_changed'])): ?><div class="notice">Database or profile changes also require review of saved currency IDs in Character Services, Character Market, Castle Siege and any custom modules. Setup changes only the explicitly selected future store and Community Rewards bindings.</div><?php setupCheck('I reviewed currency destinations for the selected database and profile','currency_review'); ?><?php endif; ?><?php setupCheck('Save this configuration and grant Owner access to the account above','confirm'); ?><button>Save & lock setup</button></form>
<?php endif; ?>
</main><?php if ($unlocked): ?><footer><div><?php if ($step >= 2): setupForm('back'); ?><button class="secondary">Back</button></form><?php endif; ?><?php setupForm('restart'); ?><button class="secondary">Start over</button></form><?php setupForm('lock'); ?><button class="secondary">Lock setup now</button></form></div><small>Starting over reloads configuration. Schema additions already applied are retained.</small></footer><?php else: ?><footer><small>Based on WebEngine CMS · MIT license · Local setup assets</small></footer><?php endif; ?></div></body></html>

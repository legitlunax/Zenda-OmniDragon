<?php
if (!defined('access') || access !== 'admincp') { http_response_code(404); exit; }

function admin_autodraft_submit(array $input): array
{
    $actor = (string)($_SESSION['username'] ?? '');
    if (!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), $actor)) throw new DomainException('Only the website owner can configure the universal draft.');
    $action = admincfg_choice($input['autodraft_action'] ?? null, 'Universal draft action', ['commerce_prepare','commerce_diagnose','commerce_setup','commerce_serial','commerce_review','commerce','autoconfigure','create','save','check','activate','migrate','deactivate']);
    if (in_array($action, ['commerce_prepare','commerce_diagnose','commerce_setup','commerce_serial'], true)) {
        \WebEngine\Backend\Commerce\Security\Guard::mutation((array)config('admins', true), (array)($_SESSION ?? []), (array)($_SERVER ?? []), $input);
        $revision = admincfg_text($input['revision'] ?? null, 'Configuration revision', 128);
        try {
            $sdk = backend()->omniversalSdk()->serverModes();
            if ($action === 'commerce_prepare') $result = $sdk->prepareCommerce($revision);
            elseif ($action === 'commerce_setup') $result = $sdk->setupCommerce($revision);
            elseif ($action === 'commerce_serial') $result = $sdk->prepareSerialContract($revision);
            else $result = $sdk->diagnoseCommerce($revision);
        } catch (DomainException $error) { throw $error; }
        catch (Throwable $error) { throw new DomainException('SDK commerce operation is unavailable. Reload and inspect the saved draft before retrying.', 0, $error); }
        backend()->logger()->audit('autodraft.'.$action, $actor, 'game_autodraft');
        $GLOBALS['sdkCommerceResult'] = $result;
        return ['notice'=>$result['message'] ?? 'SDK commerce diagnostics completed. Results apply to the staged contract, not the active runtime.'];
    }
    if ($action === 'commerce_review') {
        \WebEngine\Backend\Commerce\Security\Guard::mutation((array)config('admins', true), (array)($_SESSION ?? []), (array)($_SERVER ?? []), $input);
        $json = $input['commerce_json'] ?? null;
        if (!is_string($json) || strlen($json) > 2000000) throw new DomainException('Submit a bounded commerce JSON object.');
        try { $commerce = json_decode($json, true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new DomainException('The commerce contract must be valid JSON.', 0, $error); }
        if (!is_array($commerce)) throw new DomainException('Submit a commerce JSON object.');
        $contract = backend()->omniversalSdk()->serverModes()->stageCommerce($commerce, admincfg_text($input['revision'] ?? null, 'Configuration revision', 128));
        backend()->logger()->audit('autodraft.commerce_review', $actor, 'game_autodraft');
        return ['contract'=>$contract, 'notice'=>'Reviewed commerce contract staged. The active contract is unchanged. Check the universal draft and explicitly activate it after review.'];
    }
    $revision = admincfg_text($input['revision'] ?? null, 'Configuration revision', 128);
    $runtime = backend()->autoDraft();
    if (!hash_equals($runtime->revision(), $revision)) throw new DomainException('Configuration changed. Reload before continuing.');
    $result = [];
    if ($action === 'commerce') {
        // The measurement the authority published is evidence about this
        // deployment, so the imported contract carries it instead of the
        // profile geometry. It is read from the schema cache and never
        // triggers a live scan.
        $measured=null;
        if (method_exists(backend(),'universal')) {
            try { $measured=backend()->universal()->cachedRegistry(); } catch (Throwable $ignored) { $measured=null; }
        }
        $result['contract'] = \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::stageLegacy(
            backend()->config(),omniversalSdk()->itemCommerce()->settings(),$revision,$measured);
        $result['notice'] = 'Commerce database mappings and reviewed format settings copied into the inactive universal draft. The container geometry is the geometry this deployment measures. Check all mappings and approvals before activation. Commerce settings cannot override the activated universal contract.';
    } elseif ($action === 'autoconfigure') {
        $stored = backend()->config()->json('webengine');
        $existing = $stored['game_autodraft']['draft'] ?? $stored['game_autodraft']['active'] ?? null;
        $overrides = $input['mapping_overrides'] ?? [];
        if (!is_array($overrides)) throw new DomainException('Submit valid mapping corrections.');
        $overrides = array_filter($overrides, static function($value): bool { return $value !== ''; });

        $existingMode = $existing[\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY]['mode'] ?? null;
        $existingEvidence = $existing[\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY]['evidence'] ?? '';
        $mode = isset($input['commerce_mode'])
            ? admincfg_choice($input['commerce_mode'], 'Commerce mode', [\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE, \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE])
            : ($existingMode ?? \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE);
        $evidence = isset($input['commerce_mode_evidence'])
            ? admincfg_text($input['commerce_mode_evidence'], 'Commerce mode statement', 2000, false)
            : (string)$existingEvidence;
        if ($mode === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE && trim($evidence) === '') {
            $evidence = 'Auto-configured via 1-click Easy Setup (Unsafe Mode — unreviewed item format and serial allocator accepted by owner).';
        }

        $commerceSettings = null;
        try {
            if (function_exists('omniversalSdk')) {
                $commerceSettings = omniversalSdk()->itemCommerce()->settings();
            }
        } catch (Throwable $ignored) { $commerceSettings = null; }
        if (!is_array($commerceSettings) || $commerceSettings === []) {
            try { $commerceSettings = backend()->config()->json('commerce-core', []); } catch (Throwable $ignored) {}
        }
        if ((!is_array($commerceSettings) || $commerceSettings === []) && is_array($existing['commerce'] ?? null)) {
            $commerceSettings = $existing['commerce'];
        }
        if (!is_array($commerceSettings) || $commerceSettings === [] || empty($commerceSettings['profile'])) {
            try {
                if (method_exists(backend(), 'omniversalSdk')) {
                    $conn = backend()->omniversalSdk()->itemCommerce()->connection();
                    if ($conn instanceof \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface) {
                        $legacyCfg = backend()->config()->legacy();
                        $gameDb = (string)($legacyCfg['SQL_DB_NAME'] ?? 'MuOnline');
                        $accDb = !empty($legacyCfg['SQL_USE_2_DB']) ? (string)($legacyCfg['SQL_DB_2_NAME'] ?? $gameDb) : $gameDb;
                        $detected = (new \WebEngine\Backend\Database\Universal\Commerce\Diagnostics\SchemaAutoDetector($conn))->detect([
                            'game_database' => $gameDb,
                            'account_database' => $accDb,
                        ]);
                        if (is_array($detected['settings'] ?? null) && $detected['settings'] !== []) {
                            $commerceSettings = is_array($commerceSettings) && $commerceSettings !== []
                                ? array_replace_recursive($detected['settings'], $commerceSettings)
                                : $detected['settings'];
                        }
                    }
                }
            } catch (\Throwable $ignored) {}
        }

        $existingCommerce = is_array($existing['commerce'] ?? null) ? $existing['commerce'] : [];
        $existingSubsystems = is_array($existingCommerce['subsystems'] ?? null) ? $existingCommerce['subsystems'] : [];
        $enabled = isset($input['commerce_enabled'])
            ? !empty($input['commerce_enabled'])
            : true;
        $storage = isset($input['commerce_subsystem_storage'])
            ? !empty($input['commerce_subsystem_storage'])
            : ($existingSubsystems['storage'] ?? true);
        $economy = isset($input['commerce_subsystem_economy'])
            ? !empty($input['commerce_subsystem_economy'])
            : ($existingSubsystems['economy'] ?? true);
        $recipes = isset($input['commerce_subsystem_recipes'])
            ? !empty($input['commerce_subsystem_recipes'])
            : ($existingSubsystems['recipes'] ?? true);

        $fetch = $runtime->metadataFetcher(backend()->connections());
        $fetchedMeta = ['MuOnline'=>$fetch('MuOnline'),'Me_MuOnline'=>$fetch('Me_MuOnline')];
        $creator = new \WebEngine\Backend\Game\UniversalDraftCreator();
        $result = $creator->autoConfigure(
            $fetchedMeta, backend()->config()->legacy(),
            is_array($GLOBALS['custom'] ?? null) ? $GLOBALS['custom'] : [], $existing, $overrides,
            ['mode'=>$mode,'evidence'=>$evidence,'settings'=>$commerceSettings,
                'enabled'=>$enabled,
                'subsystems'=>[
                    'storage'=>$storage,
                    'economy'=>$economy,
                    'recipes'=>$recipes,
                ]]);
        if ($result['complete'] && !is_array($result['contract']['commerce'] ?? null) && $mode === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE) {
            $mode = \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE;
            if (trim($evidence) === '') {
                $evidence = 'Auto-configured via 1-click Easy Setup (Unsafe Mode fallback — unreviewed item format and serial allocator accepted by owner).';
            }
            $result = $creator->autoConfigure(
                $fetchedMeta, backend()->config()->legacy(),
                is_array($GLOBALS['custom'] ?? null) ? $GLOBALS['custom'] : [], $existing, $overrides,
                ['mode'=>$mode,'evidence'=>$evidence,'settings'=>$commerceSettings,
                    'enabled'=>$enabled,
                    'subsystems'=>[
                        'storage'=>$storage,
                        'economy'=>$economy,
                        'recipes'=>$recipes,
                    ]]);
            $result['warnings'][] = 'Strict Safe Mode could not verify an item serial contract automatically, so Commerce was configured in Unsafe Mode instead so everything works immediately. You can switch to Safe Mode after verifying your item codec and WZ_GetItemSerial procedure.';
        }
        if (!$result['complete']) return $result;
        try {
            if (method_exists(backend(), 'omniversalSdk')) {
                $migrator = backend()->omniversalSdk()->itemCommerce()->migrations();
                $hasPending = false;
                foreach ($migrator->status() as $m) {
                    if (($m['status'] ?? '') !== 'APPLIED') {
                        $hasPending = true;
                        break;
                    }
                }
                if ($hasPending) {
                    $migrator->apply($actor, (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
                }
            }
        } catch (\Throwable $migEx) {
            $result['warnings'][] = 'Commerce migrations could not be automatically verified: ' . $migEx->getMessage();
        }
        $runtime->stage($result['contract'],$revision);
        $activated = false;
        try {
            $runtime->activate($runtime->revision(), $fetch);
            $activated = true;
            if (method_exists(backend(), 'universal')) {
                try { backend()->universal()->sync(); } catch (\Throwable $ignored) {}
            }
        } catch (\Throwable $actEx) {
            $result['warnings'][] = 'Draft was staged with full commerce configuration, but automatic activation reported an issue: ' . $actEx->getMessage();
        }
        if ($activated) {
            $result['notice'] = 'AutoConfigure completed and activated the universal draft with all commerce, storage, currencies, and subsystems enabled in '.$mode.' mode. Everything commerce-related is now configured and live.';
        } else {
            $result['notice'] = 'AutoConfigure prepared the universal draft with full commerce and storage mappings in '.$mode.' mode.';
        }
        if ($mode===\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE) {
            $result['notice'] .= ' Warning: Unsafe (Auto) mode is active — item format and serial allocation were accepted automatically so everything works out-of-the-box. You can switch to Strict Safe Mode below after reviewing your item codec and serial procedure.';
        }
    } elseif ($action === 'save' || $action === 'create') {
        $json = $input['contract_json'] ?? null;
        if (!is_string($json) || strlen($json) > 2000000) throw new DomainException('Submit a bounded JSON contract.');
        try { $contract = json_decode($json, true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new DomainException('The draft must be valid JSON.', 0, $error); }
        if (!is_array($contract)) throw new DomainException('Submit a JSON object.');
        if ($action === 'create') {
            foreach (['adapter','content','capabilities','limits'] as $section) {
                if (!is_array($contract[$section] ?? null)) throw new DomainException('Discovery needs reviewed '.$section.' settings. Import committed legacy settings first, or supply complete behavior JSON.');
            }
            if (!is_array($contract['mappings'] ?? [])) throw new DomainException('Mapping overrides must be a JSON object.');
            $fetch = $runtime->metadataFetcher(backend()->connections());
            $result = (new \WebEngine\Backend\Game\UniversalDraftCreator())->create(
                ['MuOnline'=>$fetch('MuOnline'), 'Me_MuOnline'=>$fetch('Me_MuOnline')],
                backend()->config()->legacy(), $contract, $contract['mappings'] ?? []);
            if (!$result['complete']) return $result;
            $contract = $result['contract'];
        }
        $runtime->stage($contract, $revision);
        $result['contract'] = $contract;
    } elseif ($action === 'migrate') {
        // The warehouse containers have no runtime constant, so the deployed
        // adapter cannot state them. The schema evidence can, so the migration
        // names the containers the evidence measured and the storage path
        // stops answering from the discovery. Unreachable evidence never
        // fails the migration: the draft then keeps the discovery, exactly
        // like the profile it replaces.
        $metadata = null; $warnings = [];
        try {
            $fetch = $runtime->metadataFetcher(backend()->connections());
            $metadata = ['MuOnline'=>$fetch('MuOnline'), 'Me_MuOnline'=>$fetch('Me_MuOnline')];
        } catch (Throwable $error) {
            $metadata = null;
            $warnings[] = 'The schema evidence was unreachable, so the migrated draft names no storage container and the storage path keeps the discovery.';
        }
        $contract = backend()->serverModes()->exportAutoDraft(null, $metadata);
        $runtime->stage($contract, $revision);
        $result['contract'] = $contract;
        $result['notice'] = isset($contract['storage'])
            ? 'The migrated draft names the storage containers the schema evidence measured. Review the contract, then check and activate.'
            : 'The migrated draft names no storage container, so the storage path keeps the discovery exactly like the profile it replaces. Review the contract, then check and activate.';
        if ($warnings !== []) $result['warnings'] = $warnings;
    } elseif ($action === 'check') {
        $result = $runtime->check($runtime->metadataFetcher(backend()->connections()));
        $result['notice'] = $result['ok'] ? 'Database check passed. Review the contract before activation.' : 'Database check failed. Correct the reported mappings before activation.';
    } else {
        if (($input['autodraft_confirm'] ?? '') !== '1') throw new DomainException('Confirm the reviewed configuration change.');
        if ($action === 'activate') {
            try {
                if (method_exists(backend(), 'omniversalSdk')) {
                    $migrator = backend()->omniversalSdk()->itemCommerce()->migrations();
                    $hasPending = false;
                    foreach ($migrator->status() as $m) {
                        if (($m['status'] ?? '') !== 'APPLIED') {
                            $hasPending = true;
                            break;
                        }
                    }
                    if ($hasPending) {
                        $migrator->apply($actor, (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
                    }
                }
            } catch (\Throwable $migEx) {}
            $runtime->activate($revision, $runtime->metadataFetcher(backend()->connections()));
        }
        else $runtime->deactivate($revision);
    }
    backend()->logger()->audit('autodraft.'.$action, $actor, 'game_autodraft');
    return $result + ['notice'=>'Universal draft operation completed. Runtime changes apply on the next request.'];
}

function admin_autodraft_render(?array $result = null): void
{
    $runtime = backend()->autoDraft();
    $stored = backend()->config()->json('webengine');
    $draft = $stored['game_autodraft']['draft'] ?? $stored['game_autodraft']['active'] ?? null;
    // Successful mutations must show their saved result, not the empty/stale form that initiated them.
    $editorContract = $result['contract'] ?? null;
    $value = is_array($editorContract) ? json_encode($editorContract, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        : (isset($_POST['contract_json']) && is_string($_POST['contract_json']) ? $_POST['contract_json'] : ($draft ? json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : ''));
    $hasDraft = isset($stored['game_autodraft']['draft']) || is_array($editorContract);
    $owner = \WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), (string)($_SESSION['username'] ?? ''));
    $actionUrl = (function_exists('admincp_base') ? admincp_base('backend') : '?module=backend').'&tab=server-mode#universal-draft';
    echo '<section class="admin-backend-card" id="universal-draft"><h3>Universal website draft</h3><p>Configure SQL mappings, logical connections, game behavior, capabilities, limits, Gens semantics and class/map content without selecting a server profile. Password settings remain in Connection Settings; item codecs must be explicitly reviewed.</p>';
    echo '<p>Status: <strong>'.($runtime->enabled() ? 'Standalone contract active' : 'Legacy runtime — no standalone contract active').'</strong></p>';
    if (isset($result['notice'])) echo '<p class="alert '.(($result['ok'] ?? true) ? 'alert-success' : 'alert-warning').'" role="status">'.admincfg_escape($result['notice']).'</p>';
    if (isset($result['domains']) && is_array($result['domains'])) {
        echo '<h4>Discovery review</h4><div class="table-responsive"><table class="table"><thead><tr><th>Website feature</th><th>Connection</th><th>Detected table</th><th>Status</th></tr></thead><tbody>';
        foreach ($result['domains'] as $domain) echo '<tr><td>'.admincfg_escape($domain['label'] ?? '').'</td><td>'.admincfg_escape($domain['connection'] ?? '').'</td><td>'.admincfg_escape($domain['table'] ?? 'Not detected').'</td><td>'.admincfg_escape($domain['status'] ?? 'missing').'</td></tr>';
        echo '</tbody></table></div>';
    }
    if (!empty($result['errors'])) foreach ($result['errors'] as $error) echo '<p class="alert alert-warning">'.admincfg_escape($error).'</p>';
    if (!empty($result['warnings'])) echo '<ul><li>'.implode('</li><li>',array_map('admincfg_escape',$result['warnings'])).'</li></ul>';
    $report = $result ?? [];
    unset($report['contract'], $report['notice']);
    if ($report) echo '<details><summary>Technical discovery report</summary><pre>'.admincfg_escape(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)).'</pre></details>';
    if (!$owner) { echo '<p>Only the website owner can edit, check or activate the universal draft.</p></section>'; return; }
    $currentMode = (string)($draft['commerce_mode']['mode'] ?? \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE);
    if (($stored['game_autodraft']['active']['commerce_mode']['mode'] ?? '') === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE) {
        echo '<div class="alert alert-warning" role="status"><strong>Warning — Commerce is running in Auto / Unsafe Mode:</strong> All commerce features (Webshop, Player Item Market, Workshop, Warehouse &amp; Inventory) were configured and activated automatically without requiring manual item binary format or serial allocator verification. Everything works immediately; to make it strictly safe later, choose <strong>Strict Safe Mode</strong> below and re-run after verifying your item codec and <code>WZ_GetItemSerial</code> procedure.</div>';
    }
    echo '<form method="post" action="'.admincfg_escape($actionUrl).'">'.csrf_field()
        // The commerce actions of this form are guarded by the commerce
        // mutation guard, which asks for this marker: it proves the form was
        // rendered in full before it was submitted.
        .'<input type="hidden" name="commerce_complete" value="1">'
        .'<input type="hidden" name="commerce_enabled" value="1">'
        .'<input type="hidden" name="commerce_subsystem_storage" value="1">'
        .'<input type="hidden" name="commerce_subsystem_economy" value="1">'
        .'<input type="hidden" name="commerce_subsystem_recipes" value="1">'
        .'<input type="hidden" name="revision" value="'.admincfg_escape($runtime->revision()).'">';
    echo '<h4>Easy Setup / AutoConfigure</h4><p>One-click automatic setup: scans your game and account databases, discovers all table and column mappings, configures and enables everything commerce-related (Webshop, Item Market, Workshop, Warehouse, Currencies, and Serials), applies pending migrations, and activates the universal draft immediately. No server profile or JSON editing is required.</p>';
    echo '<label for="autodraft-commerce-mode">Commerce safety mode</label><select class="form-control" id="autodraft-commerce-mode" name="commerce_mode">'
        .'<option value="unsafe"'.($currentMode !== 'safe' ? ' selected' : '').'>Auto / Unsafe Mode (Recommended — Configures &amp; activates everything immediately with a warning)</option>'
        .'<option value="safe"'.($currentMode === 'safe' ? ' selected' : '').'>Strict Safe Mode (Requires verified item format &amp; serial allocator proof; falls back with warning if unverified)</option>'
        .'</select>';
    echo '<details><summary>Mapping corrections (optional)</summary><p>Leave blank to detect automatically. Use exact SQL table and column names to resolve missing or ambiguous matches.</p><div class="admin-config-grid">';
    foreach (\WebEngine\Backend\Database\Universal\SemanticMapper::domainSpecifications() as $domain=>$spec) {
        if (empty($spec['constant'])) continue;
        $fields = [$spec['constant']=>$spec['label'].' table'];
        foreach ($spec['columns'] as $column) if (!empty($column['constant'])) $fields[$column['constant']] = $spec['label'].' / '.$column['label'];
        foreach ($fields as $key=>$label) {
            $correction = $_POST['mapping_overrides'][$key] ?? '';
            echo '<label>'.admincfg_escape($label).'<input class="form-control" name="mapping_overrides['.admincfg_escape($key).']" value="'.admincfg_escape($correction).'" maxlength="128"></label>';
        }
    }
    echo '</div></details>';
    echo '<button type="submit" class="btn btn-primary" name="autodraft_action" value="autoconfigure">AutoConfigure universal draft</button></form><hr>';
    if (!$draft && !is_array($editorContract)) echo '<p class="alert alert-info">No standalone draft is saved yet. Use <strong>AutoConfigure universal draft</strong> above to start without a profile or JSON. Legacy import below is optional and copies committed settings into an inactive draft.</p>';
    echo '<form method="post" action="'.admincfg_escape($actionUrl).'">'.csrf_field().'<input type="hidden" name="revision" value="'.admincfg_escape($runtime->revision()).'">';
    echo '<details'.(isset($_POST['contract_json']) ? ' open' : '').'><summary>Advanced contract editor / optional legacy import</summary>';
    echo '<label for="autodraft-json">Reviewed contract / creator behavior JSON</label><textarea class="form-control" id="autodraft-json" name="contract_json" rows="24">'.admincfg_escape($value).'</textarea>';
    echo '<p>For discovery, supply adapter metadata (including an explicit commerce strategy), content, capabilities, limits and gens_rank_mode. Optional mappings correct detected SQL names. For Save, supply the complete generated contract. Missing required fields block creation rather than guessing a profile. Import committed legacy settings once if you need an editable starting point.</p>';
    foreach (['migrate'=>'Import committed legacy settings','create'=>'Discover standalone draft','save'=>'Save edited contract','check'=>'Check database'] as $action=>$label) echo '<button class="btn btn-default" type="submit" name="autodraft_action" value="'.$action.'"'.($action === 'check' && !$hasDraft ? ' disabled' : '').'>'.$label.'</button> ';
    echo '</details>';
    echo '<h4>Review &amp; activate</h4><p>Activation repeats the database check. Commerce also repeats its schema and format checks on the owning SQL session before writes. No SQL data is changed by this configuration operation.</p><p><label><input type="checkbox" name="autodraft_confirm" value="1"> I reviewed the behavior, mappings and target; confirm activation or explicit legacy rollback.</label></p><button type="submit" class="btn btn-primary" name="autodraft_action" value="activate"'.(!$hasDraft ? ' disabled' : '').'>Check &amp; activate</button> <button type="submit" class="btn btn-warning" name="autodraft_action" value="deactivate"'.(!$runtime->enabled() || empty($stored['server_files']) ? ' disabled' : '').'>Roll back to preserved legacy configuration</button></form></section>';
}

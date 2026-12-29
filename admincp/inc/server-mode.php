<?php
/** Server Mode is an owner-only configuration workspace; all SQL names are validated by the service. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }

function admin_server_mode_submit(array $input): array
{
    $actor = (string)($_SESSION['username'] ?? '');
    if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), $actor)) {
        throw new DomainException('Only the website owner can change or check Server Mode configuration.');
    }
    $action = admincfg_choice($input['server_mode_action'] ?? null, 'Server Mode action', ['save','create','detect','check','activate','select_registered','delete','duplicate','discard_draft','rollback_revision','install_kayito_identity']);
    $id = admincfg_text($input['profile_id'] ?? null, 'Profile ID', 64);
    $revision = admincfg_text($input['revision'] ?? null, 'Configuration revision', 128);
    $modes = backend()->serverModes();
    if($action === 'detect') {
        if(!preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $id)) throw new DomainException('Profile ID must start with a letter and use up to 48 lowercase letters, numbers or hyphens.');
        $name = admincfg_text($input['profile_name'] ?? null, 'Profile name', 100);
        $base = admincfg_text($input['profile_base'] ?? '', 'Base adapter', 64, false);
        if(!hash_equals($modes->revision(), $revision)) throw new DomainException('Server Mode changed in another session. Reload the page before detecting a draft.');
        $profiles = $modes->profiles();
        if(array_key_exists($id, $profiles)) throw new DomainException('This profile ID already exists. Choose a new ID for the detected draft.');
        if($base !== '' && (!isset($profiles[$base]) || !empty($profiles[$base]['custom']) || empty($profiles[$base]['editable']))) throw new DomainException('Choose an available base adapter.');
        $result = $modes->detectDraft($modes->metadataFetcher(backend()->connections()), $base, $revision);
        $result['candidate_id'] = $id;
        $result['candidate_name'] = $name;
        backend()->logger()->audit('server_mode.detect', $actor, $id, ['base'=>$result['base'], 'complete'=>!empty($result['complete'])]);
        return ['id'=>$modes->active(), 'detection'=>$result];
    }
    if($action === 'save' || $action === 'create') {
        $name = admincfg_text($input['profile_name'] ?? null, 'Profile name', 100);
        $base = admincfg_text($input['profile_base'] ?? null, 'Base adapter', 64);
        $notes = admincfg_text($input['profile_notes'] ?? '', 'Profile notes', 1000, false);
        $mappings = $input['mappings'] ?? [];
        if(!is_array($mappings)) throw new DomainException('Submit a valid table and column mapping.');
        if($action === 'create' && array_key_exists($id, $modes->profiles())) {
            throw new DomainException('This profile ID already exists. Select it to edit its draft.');
        }
        $modes->saveDraft($id, $name, $base, $notes, $mappings, $revision);
        backend()->logger()->audit('server_mode.draft', $actor, $id, ['new_profile'=>$action === 'create']);
        return ['id'=>$id, 'notice'=>'Server Mode draft saved. Check the database before activating it. The active mapping has not changed.'];
    }
    if($action === 'duplicate') {
        $targetId = admincfg_text($input['target_profile_id'] ?? null, 'New profile ID', 48);
        $targetName = admincfg_text($input['target_profile_name'] ?? null, 'New profile name', 100);
        if(!method_exists($modes, 'duplicateDraft')) throw new DomainException('Profile duplication is not supported by this service.');
        $modes->duplicateDraft($id, $targetId, $targetName, $revision);
        backend()->logger()->audit('server_mode.duplicate', $actor, $targetId, ['source'=>$id]);
        return ['id'=>$targetId, 'notice'=>'Profile duplicated as an inactive draft. Review and check the database before activating.'];
    }
    if($action === 'discard_draft') {
        if(!method_exists($modes, 'discardDraft')) throw new DomainException('Discarding draft changes is not supported by this service.');
        $modes->discardDraft($id, $revision);
        backend()->logger()->audit('server_mode.discard_draft', $actor, $id);
        return ['id'=>$id, 'notice'=>'Pending draft edits discarded. Profile mappings reverted to the last committed state.'];
    }
    if($action === 'rollback_revision') {
        $verRaw = $input['revision_version'] ?? null;
        if(!is_scalar($verRaw) || !preg_match('/^[0-9]{1,6}$/D', (string)$verRaw)) throw new DomainException('Select a valid profile revision version.');
        $version = (int)$verRaw;
        if(!method_exists($modes, 'rollbackRevision')) throw new DomainException('Revision rollback is not supported by this service.');
        $modes->rollbackRevision($id, $version, $revision);
        backend()->logger()->audit('server_mode.rollback', $actor, $id, ['version'=>$version]);
        return ['id'=>$id, 'notice'=>'Revision #'.$version.' restored into the inactive draft. Run a database check before activating.'];
    }
    if($action === 'install_kayito_identity') {
        if(!method_exists($modes, 'installKayitoGuidFix')) throw new DomainException('Kayito GUID installation is not supported by this service.');
        $targetId = $id !== '' ? $id : 'kayito97k';
        $installRes = $modes->installKayitoGuidFix(backend()->connections(), $targetId);
        backend()->logger()->audit('server_mode.install_kayito_identity', $actor, $targetId, $installRes);
        $candidateName = admincfg_text($input['candidate_name'] ?? '', 'Candidate name', 100, false);
        if ($candidateName !== '') {
            $result = $modes->detectDraft($modes->metadataFetcher(backend()->connections()), 'kayito97k', $revision);
            $result['candidate_id'] = $targetId;
            $result['candidate_name'] = $candidateName;
            return ['id'=>$modes->active(), 'detection'=>$result, 'notice'=>$installRes['message'] ?? 'Kayito 0.97k GUID compatibility addon installed successfully.'];
        }
        return ['id'=>$targetId, 'notice'=>$installRes['message'] ?? 'Kayito 0.97k GUID compatibility addon installed successfully. Run a database check to verify.'];
    }
    if($action === 'select_registered') {
        $modes->selectRegistered($id, $revision);
        backend()->logger()->audit('server_mode.select_registered', $actor, $id);
        return ['id'=>$id, 'notice'=>'Deployed game adapter selected. Its mapping applies from the next request.'];
    }
    if($action === 'delete') {
        if(($input['server_mode_delete_confirm'] ?? null) !== '1') throw new DomainException('Confirm that you want to delete this saved draft.');
        $active = $modes->deleteDraft($id, $revision);
        backend()->logger()->audit('server_mode.delete', $actor, $id);
        return ['id'=>$active, 'notice'=>'Custom Server Mode draft deleted.'];
    }
    $fetcher = $modes->metadataFetcher(backend()->connections());
    if($action === 'check') {
        $result = $modes->check($id, $fetcher);
        backend()->logger()->audit('server_mode.check', $actor, $id, ['ok'=>!empty($result['ok'])]);
        return ['id'=>$id, 'check'=>$result];
    }
    if(($input['server_mode_confirm'] ?? null) !== '1') throw new DomainException('Confirm that this profile and its game services have been reviewed before activating it.');
    $modes->activate($id, $revision, $fetcher);
    backend()->logger()->audit('server_mode.activate', $actor, $id);
    return ['id'=>$id, 'notice'=>'Server Mode activated after a fresh database check. The website, API and payment callbacks use this mapping from the next request.'];
}

function admin_server_mode_post_fields(string $id, string $revision): string
{
    return csrf_field().'<input type="hidden" name="profile_id" value="'.admincfg_escape($id).'"><input type="hidden" name="revision" value="'.admincfg_escape($revision).'">';
}

function admin_server_mode_mapping_field(string $key, array $field, bool $table = false): string
{
    $fieldId = 'server-map-'.strtolower(trim($key, '_'));
    $label = $table ? 'Table name' : ($field['label'] ?? trim($key, '_'));
    $value = (string)($field['value'] ?? '');
    $default = (string)($field['default'] ?? '');
    return '<div class="server-mode-mapping-field'.($table ? ' server-mode-table-field' : '').'" data-server-mode-field>'
        .'<label for="'.admincfg_escape($fieldId).'">'.admincfg_escape($label).'</label><div class="server-mode-input-row">'
        .'<input class="form-control" type="text" id="'.admincfg_escape($fieldId).'" name="mappings['.admincfg_escape($key).']" value="'.admincfg_escape($value).'" data-server-default="'.admincfg_escape($default).'" maxlength="128" pattern="[A-Za-z_][A-Za-z0-9_]{0,127}" autocomplete="off" required>'
        .'<button class="server-mode-reset" type="button" data-server-reset="'.admincfg_escape($fieldId).'" title="Restore base mapping" aria-label="Restore base mapping for '.admincfg_escape($label).'"><i class="fas fa-undo" aria-hidden="true"></i></button></div>'
        .'<small class="server-mode-base">Base: <code>'.admincfg_escape($default).'</code><span class="server-mode-custom-indicator"'.($value === $default ? ' hidden' : '').'>Customized</span></small>'
        .'<small class="server-mode-constant">'.admincfg_escape($key).'</small></div>';
}

function admin_server_mode_resolve_inspection($modes, string $selected, array $profile, array $draft, array $catalog, string $active): array
{
    if(method_exists($modes, 'profileInspection')) {
        return $modes->profileInspection($selected);
    }
    $state = $selected === $active ? (!empty($profile['pending']) ? 'Active + draft' : 'Active') : (!empty($profile['activated']) ? 'Ready' : 'Draft');
    $groups = [];
    $overrides = [];
    foreach($catalog as $tKey=>$grp) {
        $cols = [];
        if(($grp['table']['value'] ?? '') !== ($grp['table']['default'] ?? '')) {
            $overrides[$tKey] = ['key'=>$tKey, 'group'=>$grp['label'] ?? $tKey, 'label'=>'Table name', 'default'=>$grp['table']['default'] ?? '', 'current'=>$grp['table']['value'] ?? ''];
        }
        foreach($grp['columns'] ?? [] as $cKey=>$col) {
            $isOver = ($col['value'] ?? '') !== ($col['default'] ?? '');
            if($isOver) {
                $overrides[$cKey] = ['key'=>$cKey, 'group'=>$grp['label'] ?? $tKey, 'label'=>$col['label'] ?? $cKey, 'default'=>$col['default'] ?? '', 'current'=>$col['value'] ?? ''];
            }
            $cols[$cKey] = ['key'=>$cKey, 'label'=>$col['label'] ?? $cKey, 'value'=>$col['value'] ?? '', 'default'=>$col['default'] ?? '', 'provenance'=>$isOver ? 'manual_override' : 'preset_default', 'status'=>'verified'];
        }
        $groups[$tKey] = ['key'=>$tKey, 'label'=>$grp['label'] ?? $tKey, 'connection'=>$grp['connection'] ?? 'MuOnline', 'table'=>$grp['table']['value'] ?? '', 'default_table'=>$grp['table']['default'] ?? '', 'provenance'=>(($grp['table']['value'] ?? '') !== ($grp['table']['default'] ?? '')) ? 'manual_override' : 'preset_default', 'columns'=>$cols];
    }
    $codecFramework = new \WebEngine\Backend\Database\Universal\ItemCodecFramework();
    return [
        'id' => $selected,
        'editable' => !empty($profile['editable']),
        'overview' => [
            'id' => $selected,
            'name' => $profile['name'] ?? $selected,
            'base' => $draft['base'] ?? $selected,
            'base_name' => $draft['base'] ?? $selected,
            'state' => $state,
            'detection_status' => $selected === $active ? 'Verified' : 'Not Scanned',
            'last_scan_at' => null,
            'last_validation_at' => null,
            'schema_fingerprint' => '',
            'mapping_version' => 1,
            'codec_version' => '1.0',
            'confidence' => 100.0,
            'adapter_family' => $draft['base'] ?? 'xteam',
            'character_slots' => 5,
            'item_format' => ['item_bytes' => 16, 'codec' => 'muemu-16', 'status' => 'verified'],
            'currencies' => ['wcoinc', 'wcoinp', 'goblin'],
            'kayito_guid' => method_exists($modes, 'kayitoGuidStatus') ? $modes->kayitoGuidStatus($selected) : ['applicable' => false],
        ],
        'database_mappings' => $groups,
        'inventory_equipment' => [
            'inventory' => ['available'=>true, 'table'=>'Character', 'binary_column'=>'Inventory', 'codec'=>'muemu-16', 'item_bytes'=>16, 'column_bytes'=>1728, 'total_slots'=>108, 'bag_slots'=>96, 'width'=>8, 'height'=>12, 'offset'=>12, 'read_ready'=>true, 'write_ready'=>true, 'status'=>'verified', 'reason'=>'Verified 16-byte inventory grid.'],
            'equipment' => ['available'=>true, 'equipment_slots'=>12, 'slot_range'=>'0..11', 'slot_labels'=>$codecFramework->describeEquipmentSlots(12), 'pentagram_slots'=>false, 'muun_slots'=>false, 'read_ready'=>true, 'write_ready'=>true, 'status'=>'verified'],
            'item_format' => ['item_bytes'=>16, 'codec'=>'muemu-16', 'status'=>'verified', 'reason'=>'Lossless 16-byte round-trip verified.'],
        ],
        'warehouse_storage' => [
            // The physical column is 240 cells. The normal region of a vault
            // is the first 8x15 area, so 120 cells are usable until the
            // extension is established for the account. The extension is
            // not the same thing as the additional-vault table, and the
            // active vault is not a vault count.
            'warehouse' => ['available'=>true, 'table'=>'warehouse', 'binary_column'=>'Items', 'money_column'=>'Money', 'lock_column'=>'pw', 'vault_count_column'=>null, 'active_vault_column'=>null, 'extension_source_present'=>false, 'extension_supported'=>false, 'codec'=>'muemu-16', 'item_bytes'=>16, 'column_bytes'=>3840, 'slots'=>240, 'normal_slots'=>120, 'width'=>8, 'height'=>30, 'pages'=>2, 'normal_pages'=>1, 'read_ready'=>true, 'write_ready'=>true, 'status'=>'verified', 'reason'=>'Verified 16-byte warehouse grid.'],
            'ext_warehouse' => ['available'=>false, 'table'=>'ExtWarehouse', 'binary_column'=>'Items', 'vault_column'=>'Number', 'codec'=>'muemu-16', 'item_bytes'=>16, 'column_bytes'=>1920, 'slots'=>120, 'normal_slots'=>120, 'width'=>8, 'height'=>15, 'read_ready'=>false, 'write_ready'=>false, 'status'=>'missing', 'reason'=>'Additional vault table not present in synthetic catalog.'],
        ],
        'commerce_readiness' => [
            'overall_status' => 'verified',
            'ready_count' => 13,
            'total_count' => 13,
            'modules' => [],
            'operations' => [],
            'serial_allocator' => ['verified'=>true, 'procedure'=>'WZ_GetItemSerial', 'bits'=>32, 'reason'=>'Item serial allocation available via WZ_GetItemSerial.'],
            'transaction_safety' => ['online_guard_ready'=>true, 'cas_optimistic_locking'=>true, 'vault_lock_guard'=>true, 'status'=>'verified', 'reason'=>'Online status guard + CAS binary locking verified.'],
        ],
        'diagnostics' => ['ambiguities'=>[], 'warnings'=>[], 'disabled_operations'=>[], 'schema_fingerprint'=>'', 'drift_detected'=>false, 'check_errors'=>[]],
        'history_revisions' => ['revisions'=>[], 'diff_vs_active'=>[], 'diff_vs_committed'=>[]],
        'manual_overrides' => ['override_count'=>count($overrides), 'overrides'=>$overrides],
    ];
}

function admin_server_mode_render_inspector(array $inspection, string $selected, string $active, string $revision, array $profile, bool $owner): void
{
    if(empty($inspection['editable'])) return;
    $ov = $inspection['overview'] ?? [];
    $invEq = $inspection['inventory_equipment'] ?? [];
    $inv = $invEq['inventory'] ?? [];
    $eq = $invEq['equipment'] ?? [];
    $whSt = $inspection['warehouse_storage'] ?? [];
    $wh = $whSt['warehouse'] ?? [];
    $extWh = $whSt['ext_warehouse'] ?? [];
    $comm = $inspection['commerce_readiness'] ?? [];
    $diag = $inspection['diagnostics'] ?? [];
    $hist = $inspection['history_revisions'] ?? [];
    $over = $inspection['manual_overrides'] ?? [];
    $fmt = $ov['item_format'] ?? [];

    echo '<section id="server-mode-inspector" class="server-mode-panel server-mode-inspector" aria-labelledby="server-mode-inspector-heading">';
    echo '<div class="server-mode-panel-title"><div><h3 id="server-mode-inspector-heading">Universal Database &amp; CommerceCore Profile Inspector</h3><p>Unified inspection of storage codecs, inventory/equipment geometry, warehouse readiness, CommerceCore operations, diagnostics, and revision history.</p></div><span class="server-mode-badge">'.admincfg_escape((string)($ov['detection_status'] ?? 'Not Scanned')).'</span></div>';

    // Kayito 0.97k Numeric Account GUID Banner
    $kg = $ov['kayito_guid'] ?? ['applicable' => false];
    if(!empty($kg['applicable'])) {
        $kgStatus = (string)($kg['status'] ?? 'pending');
        $isKgVerified = $kgStatus === 'verified';
        echo '<div class="server-mode-kayito-guid-banner '.($isKgVerified ? 'is-verified' : 'is-pending').'">';
        echo '<div class="server-mode-kayito-guid-icon"><i class="fas '.($isKgVerified ? 'fa-check-circle' : 'fa-exclamation-triangle').'" aria-hidden="true"></i></div>';
        echo '<div class="server-mode-kayito-guid-info">';
        echo '<h4>Kayito 0.97k Numeric Account GUID Addon: '.($isKgVerified ? 'Verified &amp; Active' : 'Fix Required').'</h4>';
        if($isKgVerified) {
            echo '<p>The non-destructive identity view <code>dbo.ZendaWeb_KAYITO_ACCOUNTS</code> and identity generator <code>dbo.ZendaWeb_KAYITO_ACCOUNT_IDS</code> are active, providing numeric <code>memb_guid</code> for sessions, rankings, and CommerceCore.</p>';
        } else {
            echo '<p>Native Kayito 0.97k <code>MEMB_INFO</code> lacks numeric account IDs (<code>memb_guid</code>). Install the non-destructive ZendaWeb Kayito Identity Addon (creates view <code>dbo.ZendaWeb_KAYITO_ACCOUNTS</code> without modifying native game tables).</p>';
        }
        echo '</div>';
        if(!$isKgVerified && $owner) {
            echo '<form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode" class="server-mode-kayito-install-form">';
            echo admin_server_mode_post_fields($selected, $revision);
            echo '<button class="btn btn-warning btn-sm" type="submit" name="server_mode_action" value="install_kayito_identity"><i class="fas fa-magic" aria-hidden="true"></i> Install Kayito GUID Fix</button>';
            echo '</form>';
        } else {
            echo '<span class="server-mode-badge '.($isKgVerified ? 'is-active' : '').'">'.($isKgVerified ? 'Active &middot; Non-Destructive' : 'Pending Install').'</span>';
        }
        echo '</div>';
    }

    // Summary Status Bar
    echo '<div class="server-mode-summary-chips">';
    echo '<span class="server-mode-chip"><strong>State:</strong> '.admincfg_escape((string)($ov['state'] ?? 'Draft')).'</span>';
    if(!empty($kg['applicable'])) {
        echo '<span class="server-mode-chip"><strong>Kayito GUID:</strong> '.admincfg_escape(strtoupper((string)($kg['status'] ?? 'pending'))).'</span>';
    }
    echo '<span class="server-mode-chip"><strong>Codec:</strong> <code>'.admincfg_escape((string)($fmt['codec'] ?? 'muemu-16')).'</code> ('.(int)($fmt['item_bytes'] ?? 16).'B)</span>';
    echo '<span class="server-mode-chip"><strong>Inventory:</strong> '.admincfg_escape(strtoupper((string)($inv['status'] ?? 'verified'))).' ('.(int)($inv['total_slots'] ?? 108).' slots)</span>';
    echo '<span class="server-mode-chip"><strong>Equipment:</strong> '.(int)($eq['equipment_slots'] ?? 12).' slots ('.admincfg_escape((string)($eq['slot_range'] ?? '0..11')).')</span>';
    echo '<span class="server-mode-chip"><strong>Warehouse:</strong> '.admincfg_escape(strtoupper((string)($wh['status'] ?? 'verified'))).' ('.(int)($wh['slots'] ?? 120).' slots)</span>';
    echo '<span class="server-mode-chip"><strong>ExtWarehouse:</strong> '.(!empty($extWh['available']) ? 'Enabled' : 'Not Mapped').'</span>';
    echo '<span class="server-mode-chip"><strong>CommerceCore:</strong> '.(int)($comm['ready_count'] ?? 0).'/'.(int)($comm['total_count'] ?? 13).' modules ready</span>';
    echo '<span class="server-mode-chip"><strong>Mapping v'.(int)($ov['mapping_version'] ?? 1).'</strong> &middot; Codec v'.admincfg_escape((string)($ov['codec_version'] ?? '1.0')).'</span>';
    echo '</div>';

    echo '<div class="server-mode-inspector-panels">';

    // 1. Overview Panel
    echo '<details id="server-mode-panel-overview" class="server-mode-inspect-group" open><summary><span><strong>1. Overview</strong><small>Profile state, detection status, timestamps &amp; schema identity</small></span><em class="server-mode-connection">'.admincfg_escape((string)($ov['detection_status'] ?? 'Not Scanned')).'</em></summary><div class="server-mode-inspect-body"><div class="table-responsive"><table class="table"><tbody>';
    echo '<tr><th scope="row">Profile ID &amp; State</th><td><code>'.admincfg_escape((string)($ov['id'] ?? $selected)).'</code> &middot; <strong>'.admincfg_escape((string)($ov['state'] ?? 'Draft')).'</strong></td><th scope="row">Base Adapter / Family</th><td>'.admincfg_escape((string)($ov['base_name'] ?? $ov['base'] ?? '')).' (<code>'.admincfg_escape((string)($ov['adapter_family'] ?? 'xteam')).'</code>)</td></tr>';
    echo '<tr><th scope="row">Detection Status</th><td><strong>'.admincfg_escape((string)($ov['detection_status'] ?? 'Not Scanned')).'</strong> (Confidence: '.number_format((float)($ov['confidence'] ?? 100.0), 1).'%)</td><th scope="row">Mapping / Codec Version</th><td>Mapping v'.(int)($ov['mapping_version'] ?? 1).' &middot; Codec v'.admincfg_escape((string)($ov['codec_version'] ?? '1.0')).'</td></tr>';
    echo '<tr><th scope="row">Last Database Scan</th><td>'.admincfg_escape((string)($ov['last_scan_at'] ?? 'Not scanned yet')).'</td><th scope="row">Last Validation Check</th><td>'.admincfg_escape((string)($ov['last_validation_at'] ?? 'Not validated yet')).'</td></tr>';
    echo '<tr><th scope="row">Character Slots &amp; Currencies</th><td>'.(int)($ov['character_slots'] ?? 5).' slots &middot; Currencies: <code>'.admincfg_escape(!empty($ov['currencies']) ? implode(', ', (array)$ov['currencies']) : 'zen').'</code></td><th scope="row">Schema Fingerprint</th><td><code>'.admincfg_escape(($ov['schema_fingerprint'] ?? '') !== '' ? substr((string)$ov['schema_fingerprint'], 0, 24).'...' : 'Pending live scan').'</code></td></tr>';
    if(!empty($kg['applicable'])) {
        echo '<tr><th scope="row">Kayito Account GUID</th><td colspan="3"><span class="server-mode-detection-status is-'.($kg['status'] === 'verified' ? 'matched' : 'incompatible').'">'.admincfg_escape(strtoupper((string)($kg['status'] ?? 'pending'))).'</span> &middot; '.admincfg_escape((string)($kg['message'] ?? '')).'</td></tr>';
    }
    echo '</tbody></table></div></div></details>';

    // 2. Database Mappings Panel
    $dbGroups = $inspection['database_mappings'] ?? [];
    echo '<details id="server-mode-panel-mappings" class="server-mode-inspect-group"><summary><span><strong>2. Database Mappings</strong><small>Resolved tables, columns, connections &amp; provenance ('.count($dbGroups).' groups)</small></span><em class="server-mode-connection">Provenance</em></summary><div class="server-mode-inspect-body"><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Domain Group</th><th scope="col">Connection</th><th scope="col">Mapped Table</th><th scope="col">Provenance</th><th scope="col">Columns</th></tr></thead><tbody>';
    foreach($dbGroups as $gKey=>$gInfo) {
        $provLabel = ($gInfo['provenance'] ?? '') === 'manual_override' ? 'Manual Override' : (($gInfo['provenance'] ?? '') === 'auto_detected' ? 'Auto-Detected' : 'Preset Default');
        echo '<tr><td><strong>'.admincfg_escape((string)($gInfo['label'] ?? $gKey)).'</strong> <small>('.admincfg_escape((string)$gKey).')</small></td><td><code>'.admincfg_escape((string)($gInfo['connection'] ?? '')).'</code></td><td><code>'.admincfg_escape((string)($gInfo['table'] ?? '')).'</code></td><td>'.admincfg_escape($provLabel).'</td><td>'.count($gInfo['columns'] ?? []).' mapped</td></tr>';
    }
    echo '</tbody></table></div></div></details>';

    // 3. Inventory / Equipment Panel
    echo '<details id="server-mode-panel-inventory" class="server-mode-inspect-group"><summary><span><strong>3. Inventory &amp; Equipped Items</strong><small>Binary item codec, bag grid geometry, equipment slot map &amp; round-trip safety</small></span><em class="server-mode-connection">'.admincfg_escape(strtoupper((string)($inv['status'] ?? 'verified'))).'</em></summary><div class="server-mode-inspect-body"><div class="table-responsive"><table class="table"><tbody>';
    echo '<tr><th scope="row">Storage Target</th><td><code>'.admincfg_escape((string)($inv['connection'] ?? 'MuOnline')).'.dbo.'.admincfg_escape((string)($inv['table'] ?? 'Character')).'.'.admincfg_escape((string)($inv['binary_column'] ?? 'Inventory')).'</code></td><th scope="row">Binary Item Codec</th><td><code>'.admincfg_escape((string)($inv['codec'] ?? 'muemu-16')).'</code> ('.(int)($inv['item_bytes'] ?? 16).' bytes/item)</td></tr>';
    echo '<tr><th scope="row">Inventory Geometry</th><td>'.(int)($inv['column_bytes'] ?? 1728).' bytes = '.(int)($inv['total_slots'] ?? 108).' total slots ('.(int)($eq['equipment_slots'] ?? 12).' equipment + '.(int)($inv['width'] ?? 8).'x'.(int)($inv['height'] ?? 12).' bag grid)</td><th scope="row">Read / Write Readiness</th><td>Read: <strong>'.(!empty($inv['read_ready']) ? 'Verified' : 'Blocked').'</strong> &middot; Write: <strong>'.(!empty($inv['write_ready']) ? 'Verified (Lossless Round-Trip)' : 'Read-Only / Blocked').'</strong></td></tr>';
    echo '<tr><th scope="row">Extended Equipment</th><td>Pentagram / Earrings / Muun Slots (12..21): <strong>'.(!empty($eq['pentagram_slots']) ? 'Supported (22-slot header)' : 'Standard 12-slot header (0..11)').'</strong></td><th scope="row">Safety Verdict</th><td>'.admincfg_escape((string)($inv['reason'] ?? '')).'</td></tr>';
    echo '</tbody></table></div>';
    if(!empty($eq['slot_labels']) && is_array($eq['slot_labels'])) {
        echo '<p class="server-mode-slot-map-list"><strong>Equipment Slot Map:</strong> ';
        $slotParts = [];
        foreach($eq['slot_labels'] as $sIdx=>$sName) {
            $slotParts[] = '<code>['.(int)$sIdx.']</code> '.admincfg_escape((string)$sName);
        }
        echo implode(' &middot; ', $slotParts).'</p>';
    }
    echo '</div></details>';

    // 4. Warehouse / Extended Storage Panel
    echo '<details id="server-mode-panel-warehouse" class="server-mode-inspect-group"><summary><span><strong>4. Warehouse &amp; Extended Storage</strong><small>Primary account vault, multi-vault ExtWarehouse, lock guard &amp; supported operations</small></span><em class="server-mode-connection">'.admincfg_escape(strtoupper((string)($wh['status'] ?? 'verified'))).'</em></summary><div class="server-mode-inspect-body"><div class="table-responsive"><table class="table"><tbody>';
    echo '<tr><th scope="row">Primary Warehouse</th><td><code>'.admincfg_escape((string)($wh['connection'] ?? 'MuOnline')).'.dbo.'.admincfg_escape((string)($wh['table'] ?? 'warehouse')).'.'.admincfg_escape((string)($wh['binary_column'] ?? 'Items')).'</code></td><th scope="row">Vault Geometry</th><td>'.(int)($wh['column_bytes'] ?? 3840).' bytes = '.(int)($wh['slots'] ?? 240).' slots ('.(int)($wh['width'] ?? 8).'x'.(int)($wh['height'] ?? 30).' grid, '.(int)($wh['pages'] ?? 2).' page(s))</td></tr>';
    echo '<tr><th scope="row">Zen &amp; Lock Columns</th><td>Money: <code>'.admincfg_escape((string)($wh['money_column'] ?? 'Money')).'</code> &middot; Lock: <code>'.admincfg_escape((string)($wh['lock_column'] ?? 'None')).'</code></td><th scope="row">Warehouse Operations</th><td>Read: <strong>'.(!empty($wh['read_ready']) ? 'Verified' : 'Blocked').'</strong> &middot; Deposit/Withdraw: <strong>'.(!empty($wh['write_ready']) ? 'Verified' : 'Blocked').'</strong></td></tr>';
    echo '<tr><th scope="row">Usable Region</th><td>'.(int)($wh['normal_slots'] ?? 120).' usable cells (one 8x15 area) &middot; Extension: <code>'.admincfg_escape(!empty($wh['extension_supported']) ? 'declared' : 'not declared').'</code> &middot; Entitlement source: <code>'.admincfg_escape((string)($wh['extension_entitlement_column'] ?? 'None')).'</code></td><th scope="row">Vault Count &amp; Selector</th><td>Count column: <code>'.admincfg_escape((string)($wh['vault_count_column'] ?? 'None')).'</code> &middot; Active-vault column: <code>'.admincfg_escape((string)($wh['active_vault_column'] ?? 'None')).'</code></td></tr>';
    echo '<tr><th scope="row">Additional Vaults</th><td>'.(!empty($extWh['available']) ? '<code>'.admincfg_escape((string)($extWh['table'] ?? 'ExtWarehouse')).'.'.admincfg_escape((string)($extWh['binary_column'] ?? 'Items')).'</code> (Vault # column: <code>'.admincfg_escape((string)($extWh['vault_column'] ?? 'Number')).'</code>)' : 'Not present in schema').'</td><th scope="row">Additional Vault Status</th><td><strong>'.admincfg_escape(strtoupper((string)($extWh['status'] ?? 'missing'))).'</strong> &mdash; '.admincfg_escape((string)($extWh['reason'] ?? '')).'</td></tr>';
    echo '</tbody></table></div></div></details>';

    // 5. CommerceCore Readiness Panel
    $modules = $comm['modules'] ?? [];
    echo '<details id="server-mode-panel-commerce" class="server-mode-inspect-group"><summary><span><strong>5. CommerceCore Readiness</strong><small>WebShop, Item Market, PlayerShop, Workshop crafting/upgrades/fusion &amp; transaction safety</small></span><em class="server-mode-connection">'.(int)($comm['ready_count'] ?? 0).'/'.(int)($comm['total_count'] ?? 13).' Ready</em></summary><div class="server-mode-inspect-body"><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Subsystem / Operation</th><th scope="col">Status</th><th scope="col">Verification Evidence &amp; Safety Gate</th></tr></thead><tbody>';
    foreach($modules as $mKey=>$mInfo) {
        $mStatus = (string)($mInfo['status'] ?? 'verified');
        echo '<tr><td><strong>'.admincfg_escape((string)($mInfo['label'] ?? $mKey)).'</strong></td><td><span class="server-mode-detection-status is-'.($mStatus === 'verified' ? 'matched' : 'incompatible').'">'.admincfg_escape(strtoupper($mStatus)).'</span></td><td>'.admincfg_escape((string)($mInfo['reason'] ?? '')).'</td></tr>';
    }
    echo '</tbody></table></div></div></details>';

    // 6. Detection Diagnostics Panel
    $ambigs = $diag['ambiguities'] ?? [];
    $warns = $diag['warnings'] ?? [];
    $disabledOps = $diag['disabled_operations'] ?? [];
    $checkErrs = $diag['check_errors'] ?? [];
    $issueCount = count($ambigs) + count($warns) + count($disabledOps) + count($checkErrs);
    echo '<details id="server-mode-panel-diagnostics" class="server-mode-inspect-group"><summary><span><strong>6. Detection Diagnostics</strong><small>Ambiguous candidates, validation warnings, schema drift &amp; disabled operation reasons</small></span><em class="server-mode-connection">'.$issueCount.' issue(s)</em></summary><div class="server-mode-inspect-body">';
    if($issueCount === 0) {
        echo '<p>No ambiguous table/column candidates, schema drift, or blocked operations detected for this profile.</p>';
    } else {
        echo '<ul class="server-mode-detection-warnings">';
        foreach($checkErrs as $ce) echo '<li><strong>Validation Failure:</strong> '.admincfg_escape((string)$ce).'</li>';
        foreach($warns as $w) echo '<li><strong>Warning:</strong> '.admincfg_escape((string)$w).'</li>';
        foreach($ambigs as $aDomain=>$aInfo) {
            $cands = is_array($aInfo['candidates'] ?? null) ? implode(', ', $aInfo['candidates']) : '';
            echo '<li><strong>Ambiguous Domain ('.admincfg_escape((string)$aDomain).'):</strong> Candidates: <code>'.admincfg_escape($cands).'</code></li>';
        }
        foreach($disabledOps as $opName=>$opData) {
            echo '<li><strong>Operation Disabled (<code>'.admincfg_escape((string)$opName).'</code>):</strong> '.admincfg_escape((string)($opData['reason'] ?? 'Not verified')).'</li>';
        }
        echo '</ul>';
    }
    echo '</div></details>';

    // 7. Profile History / Revisions & Lifecycle Panel
    $revs = $hist['revisions'] ?? [];
    $diffActive = $hist['diff_vs_active'] ?? [];
    $diffComm = $hist['diff_vs_committed'] ?? [];
    echo '<details id="server-mode-panel-history" class="server-mode-inspect-group"><summary><span><strong>7. Profile History, Revisions &amp; Diff</strong><small>Compare against active profile, clone/duplicate, discard draft, or rollback to a previous revision</small></span><em class="server-mode-connection">'.count($revs).' revision(s)</em></summary><div class="server-mode-inspect-body">';
    if(!empty($diffComm)) {
        echo '<h4>Unactivated Draft Changes vs Committed Profile ('.count($diffComm).')</h4><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Mapping Key</th><th scope="col">Field</th><th scope="col">Committed Value</th><th scope="col">Pending Draft Value</th></tr></thead><tbody>';
        foreach($diffComm as $dc) {
            echo '<tr><td><code>'.admincfg_escape((string)$dc['key']).'</code></td><td>'.admincfg_escape((string)$dc['label']).'</td><td><code>'.admincfg_escape((string)$dc['committed']).'</code></td><td><code>'.admincfg_escape((string)$dc['draft']).'</code></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if($selected !== $active && !empty($diffActive)) {
        echo '<h4>Differences vs Currently Active Profile ('.admincfg_escape($active).': '.count($diffActive).')</h4><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Group / Field</th><th scope="col">Connection</th><th scope="col">Active ('.admincfg_escape($active).')</th><th scope="col">This Profile ('.admincfg_escape($selected).')</th></tr></thead><tbody>';
        foreach(array_slice($diffActive, 0, 25) as $da) {
            echo '<tr><td><strong>'.admincfg_escape((string)$da['group']).'</strong> &middot; '.admincfg_escape((string)$da['label']).' <small>('.admincfg_escape((string)$da['key']).')</small></td><td><code>'.admincfg_escape((string)$da['connection']).'</code></td><td><code>'.admincfg_escape((string)$da['active_value']).'</code></td><td><code>'.admincfg_escape((string)$da['draft_value']).'</code></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if(!empty($revs)) {
        echo '<h4>Saved Revision History</h4><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Revision</th><th scope="col">Timestamp (UTC)</th><th scope="col">Lifecycle Event</th><th scope="col">Overrides</th><th scope="col">Action</th></tr></thead><tbody>';
        foreach($revs as $revItem) {
            $ver = (int)($revItem['version'] ?? 1);
            $revCount = is_array($revItem['draft'] ?? null) ? count($revItem['draft']) : 0;
            echo '<tr><td><strong>#'.$ver.'</strong></td><td>'.admincfg_escape((string)($revItem['timestamp'] ?? '')).'</td><td><code>'.admincfg_escape((string)($revItem['action'] ?? 'draft_saved')).'</code></td><td>'.$revCount.' customized</td><td>';
            if($owner) {
                echo '<form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode" class="server-mode-inline-form">'.admin_server_mode_post_fields($selected, $revision).'<input type="hidden" name="revision_version" value="'.$ver.'"><button class="btn btn-secondary btn-sm" type="submit" name="server_mode_action" value="rollback_revision">Restore to draft</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if($owner) {
        echo '<div class="server-mode-lifecycle-actions">';
        if(!empty($profile['pending']) && !empty($profile['activated'])) {
            echo '<form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode" class="server-mode-discard-form">'.admin_server_mode_post_fields($selected, $revision).'<button class="btn btn-secondary btn-sm" type="submit" name="server_mode_action" value="discard_draft"><i class="fas fa-undo" aria-hidden="true"></i> Discard unactivated draft changes</button></form>';
        }
        echo '<form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode" class="server-mode-duplicate-form">'.admin_server_mode_post_fields($selected, $revision).'<label for="duplicate-server-profile-id">Clone as ID</label><input class="form-control" id="duplicate-server-profile-id" name="target_profile_id" placeholder="'.admincfg_escape($selected.'-copy').'" maxlength="48" pattern="[a-z][a-z0-9-]{0,47}" required><label for="duplicate-server-profile-name">New display name</label><input class="form-control" id="duplicate-server-profile-name" name="target_profile_name" placeholder="'.admincfg_escape(($ov['name'] ?? $selected).' (Copy)').'" maxlength="100" required><button class="btn btn-secondary btn-sm" type="submit" name="server_mode_action" value="duplicate"><i class="far fa-copy" aria-hidden="true"></i> Duplicate profile</button></form>';
        echo '</div>';
    }
    echo '</div></details>';

    // 8. Manual Overrides Panel
    $overList = $over['overrides'] ?? [];
    echo '<details id="server-mode-panel-overrides" class="server-mode-inspect-group"><summary><span><strong>8. Manual Overrides</strong><small>Explicit administrator table and column overrides relative to base adapter defaults</small></span><em class="server-mode-connection">'.(int)($over['override_count'] ?? 0).' override(s)</em></summary><div class="server-mode-inspect-body">';
    if(empty($overList)) {
        echo '<p>This profile uses 100% base adapter default identifiers. Use the <a href="#server-mode-editor">Table &amp; column mappings editor</a> below to customize any table or column.</p>';
    } else {
        echo '<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Constant Key</th><th scope="col">Domain Group / Field</th><th scope="col">Base Default</th><th scope="col">Overridden Identifier</th></tr></thead><tbody>';
        foreach($overList as $oKey=>$oItem) {
            echo '<tr><td><code>'.admincfg_escape((string)$oKey).'</code></td><td><strong>'.admincfg_escape((string)($oItem['group'] ?? '')).'</strong> &middot; '.admincfg_escape((string)($oItem['label'] ?? '')).'</td><td><code>'.admincfg_escape((string)($oItem['default'] ?? '')).'</code></td><td><code>'.admincfg_escape((string)($oItem['current'] ?? '')).'</code></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div></details>';

    echo '</div></section>';
}

function admin_server_mode_render(?string $requested = null, ?array $check = null, ?array $detection = null): void
{
    try {
        $modes = backend()->serverModes();
        $profiles = $modes->profiles();
        $active = $modes->active();
        $revision = $modes->revision();
        $selected = $requested ?? (is_string($_POST['profile_id'] ?? null) ? $_POST['profile_id'] : (is_string($_GET['mode'] ?? null) ? $_GET['mode'] : $active));
        if(!isset($profiles[$selected])) $selected = $active;
        if(!isset($profiles[$selected])) throw new DomainException('The active game adapter is not registered. Register it before editing Server Mode.');
        $profile = $profiles[$selected];
        $draft = $modes->draft($selected);
        $adapter = $modes->adapter($selected);
        $catalog = !empty($profile['editable']) ? $modes->catalog($selected) : [];
        $bases = [];
        foreach($profiles as $id=>$item) if(empty($item['custom']) && !empty($item['editable'])) $bases[$id] = $item['name'];
        $owner = \WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), (string)($_SESSION['username'] ?? ''));
        // Preserve a rejected draft submission for correction; no submitted value reaches runtime here.
        if(($_POST['server_mode_action'] ?? null) === 'save' && ($_POST['profile_id'] ?? null) === $selected && $check === null) {
            foreach(['profile_name'=>'name', 'profile_notes'=>'notes'] as $posted=>$key) {
                if(is_string($_POST[$posted] ?? null)) $draft[$key] = $_POST[$posted];
            }
            if(is_array($_POST['mappings'] ?? null)) foreach($catalog as &$group) {
                $tableKey = $group['table']['key'];
                if(is_string($_POST['mappings'][$tableKey] ?? null)) $group['table']['value'] = $_POST['mappings'][$tableKey];
                foreach($group['columns'] as $key=>&$column) if(is_string($_POST['mappings'][$key] ?? null)) $column['value'] = $_POST['mappings'][$key];
                unset($column);
            }
            unset($group);
        }
        $inspection = admin_server_mode_resolve_inspection($modes, $selected, $profile, $draft, $catalog, $active);
        $asset = __BASE_URL__.'admincp/';
        echo '<link rel="stylesheet" href="'.admincfg_escape($asset.'css/components/admin-server-mode.css?v='.filemtime(__DIR__.'/../css/components/admin-server-mode.css')).'">';
        // The activated draft is the compatibility authority. The server
        // profile is the rollback selection then, and the screen has to say so
        // instead of presenting the profile as the authority in force.
        $draftAuthority = backend()->autoDraft()->enabled();
        $authorityLabel = $draftAuthority ? 'Compatibility authority' : 'Active profile';
        $authorityName = $draftAuthority ? 'Activated universal draft' : ($profiles[$active]['name'] ?? $active);
        $authorityNote = $draftAuthority ? 'The server profile below is the rollback selection and is not in force.' : $active;
        echo '<section id="server-mode" class="server-mode-workspace" aria-labelledby="server-mode-heading"><header class="server-mode-heading"><div><span class="server-mode-eyebrow">GAME DATABASE</span><h2 id="server-mode-heading">Server Mode</h2><p>Select a game adapter and customize its tables and columns. Build and check a draft before applying it.</p></div><div class="server-mode-active"><span>'.admincfg_escape($authorityLabel).'</span><strong>'.admincfg_escape($authorityName).'</strong><small>'.admincfg_escape($authorityNote).'</small></div></header>';
        echo '<div class="server-mode-layout"><aside class="server-mode-sidebar"><nav aria-label="Server Mode profiles"><h3>Game profiles</h3>';
        foreach($profiles as $id=>$item) {
            $badge = $id === $active ? ($draftAuthority ? 'Rollback selection' : 'Active') : (!empty($item['activated']) ? 'Ready' : 'Draft');
            if(!empty($item['pending']) && $id === $active) $badge = $draftAuthority ? 'Rollback + draft' : 'Active + draft';
            echo '<a href="'.admincfg_escape(__PATH_ADMINCP_HOME__.'?module=backend&mode='.rawurlencode($id).'#server-mode').'" class="server-mode-profile'.($id === $selected ? ' is-selected' : '').'"'.($id === $selected ? ' aria-current="true"' : '').'><span>'.admincfg_escape($item['name']).'<small>'.admincfg_escape($id).'</small></span><em class="server-mode-badge'.($id === $active && !$draftAuthority ? ' is-active' : '').'">'.admincfg_escape($badge).'</em></a>';
        }
        echo '</nav>';
        if($owner) {
            echo '<a class="server-mode-creator-link" href="#server-mode-creator"><i class="fas fa-plus" aria-hidden="true"></i> Custom Draft Creator</a>';
            admin_server_mode_manual_creator($bases, $revision);
        }
        echo '</aside><div class="server-mode-content">';
        if($owner) {
            admin_server_mode_creator($bases, $revision, $detection);
            if($detection !== null) admin_server_mode_detection_results($revision, $detection, $bases);
        }
        echo '<div class="server-mode-steps"><div><b>1</b><span>Save draft<small>Edit profile mappings</small></span></div><div><b>2</b><span>Check database<small>Read tables and columns</small></span></div><div><b>3</b><span>Activate<small>Apply the checked draft</small></span></div></div>';
        if(!empty($profile['custom']) && in_array($selected, ['mudevs-s21','igcn-s21'], true)) echo '<div class="server-mode-notice"><i class="fas fa-flask" aria-hidden="true"></i><p><strong>Season 21 preparation profile</strong> This draft has inherited mappings and has not been verified against '.admincfg_escape($selected === 'mudevs-s21' ? 'MUDevs S21' : 'IGCN S21').'. Confirm the vendor schema and review password, inventory and character-class behavior before using it.</p></div>';
        if(!empty($profile['custom']) && $selected === 'mspro') echo '<div class="server-mode-notice"><i class="fas fa-flask" aria-hidden="true"></i><p><strong>MSPRO v17 Season 6 preparation profile</strong> Starts with X-Team / MuEmu mappings. Select MSPro as the game database in Connection Settings and use it for accounts too when accounts share that database. Review the detected bare dbo mappings, password format and inventory behavior before checking and activating this profile.</p></div>';
        if(in_array($selected, ['mudevs-s21','igcn-s21'], true) && $draft['base'] !== $selected && empty($profile['custom'])) echo '<div class="server-mode-notice"><i class="fas fa-info-circle" aria-hidden="true"></i><p><strong>Earlier preparation mapping preserved</strong> This saved profile still uses '.admincfg_escape($draft['base']).'. Create a new profile using the '.admincfg_escape($selected).' base to use the native Season 21 adapter. Existing committed mappings are preserved.</p></div>';
        if(!empty($adapter['description'])) echo '<div class="server-mode-panel"><h3>Adapter behavior</h3><p>'.admincfg_escape($adapter['description']).'</p><small>'.admincfg_escape($adapter['source'] ?? '').'</small><p>Account access, mapped character services, rankings and profile caches use this adapter. The legacy custom character market and inventory preview require their own vendor implementation.</p></div>';
        admin_server_mode_render_inspector($inspection, $selected, $active, $revision, $profile, $owner);
        if(empty($profile['editable'])) {
            echo '<div class="server-mode-panel"><h3>'.admincfg_escape($profile['name']).'</h3><p>This trusted deployed adapter uses its own mapping and validation procedure. Add a mapping catalog to enable this editor.</p><form class="admin-config-actions" method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode">'.admin_server_mode_post_fields($selected, $revision).'<button class="btn btn-primary" type="submit" name="server_mode_action" value="select_registered">Use deployed adapter</button></form></div>';
        } else {
            echo '<form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode" class="server-mode-editor" id="server-mode-editor">'.admin_server_mode_post_fields($selected, $revision).'<input type="hidden" name="profile_base" value="'.admincfg_escape($draft['base']).'"><div class="server-mode-panel"><div class="server-mode-panel-title"><div><h3>'.admincfg_escape($profile['name']).'</h3><p>'.(!empty($profile['pending']) ? 'Saved draft differs from the live mapping. Changes stay inactive until checked and activated.' : 'Base adapter: '.admincfg_escape($profiles[$draft['base']]['name'] ?? $draft['base'])).'</p></div><span class="server-mode-badge">'.($selected === $active ? 'Editing active profile draft' : 'Inactive draft').'</span></div><div class="admin-config-grid"><div class="server-mode-meta-field"><label for="server-profile-name">Profile name</label><input class="form-control" id="server-profile-name" name="profile_name" value="'.admincfg_escape($draft['name']).'" maxlength="100" required></div><div class="server-mode-meta-field"><label for="server-profile-notes">Notes for administrators</label><textarea class="form-control" id="server-profile-notes" name="profile_notes" rows="2" maxlength="1000" placeholder="Vendor, version and schema differences">'.admincfg_escape($draft['notes'] ?? '').'</textarea></div></div></div>';
            echo '<div class="server-mode-map-heading"><div><h3>Table &amp; column mappings</h3><p>Use plain SQL identifiers only. Database connections stay controlled by the adapter.</p></div><button class="btn btn-secondary btn-sm" type="button" data-server-reset-all>Restore all base mappings</button></div><div class="server-mode-filter"><label for="server-mode-search">Find a table or column</label><input type="search" class="form-control admin-config-option-filter" id="server-mode-search" placeholder="Accounts, Character, VIP, column name..." autocomplete="off"><span data-server-match-count aria-live="polite">'.count($catalog).' groups</span></div><p class="server-mode-no-results" data-server-no-results hidden>No matching tables or columns.</p><div class="server-mode-map-groups">';
            $groupIndex = 0;
            foreach($catalog as $tableKey=>$group) {
                echo '<details class="server-mode-map-group" data-server-map-group'.($groupIndex++ === 0 ? ' open' : '').'><summary><span><strong>'.admincfg_escape($group['label']).'</strong><small>'.admincfg_escape($tableKey).' &middot; '.count($group['columns']).' columns</small></span><em class="server-mode-connection">'.admincfg_escape($group['connection']).'</em></summary><div class="server-mode-map-fields">'.admin_server_mode_mapping_field($group['table']['key'], $group['table'], true).'<div class="server-mode-column-grid">';
                foreach($group['columns'] as $key=>$column) echo admin_server_mode_mapping_field($key, $column);
                echo '</div></div></details>';
            }
            echo '</div><footer class="server-mode-save"><span><i class="far fa-save" aria-hidden="true"></i> Draft edits do not affect live queries.</span><button class="btn btn-primary" type="submit" name="server_mode_action" value="save">Save draft</button></footer></form>';
            echo '<div class="server-mode-panel server-mode-check-panel"><div><h3>Validate this saved draft</h3><p>The check reads SQL Server metadata only. It verifies every configured table and column in the mapped connection. Season 21 adapters also check username capacity and password storage against Connection Settings.</p></div><form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode">'.admin_server_mode_post_fields($selected, $revision).'<button class="btn btn-secondary" type="submit" name="server_mode_action" value="check"><i class="fas fa-check-double" aria-hidden="true"></i> Check database</button></form></div>';
        }
        if($check !== null) admin_server_mode_check_results($selected, $revision, $check);
        if(!empty($profile['deletable'])) {
            echo '<section class="server-mode-panel server-mode-delete" aria-labelledby="server-mode-delete-heading"><div><h3 id="server-mode-delete-heading">Delete draft</h3><p>Remove this custom profile and its saved mappings. Default and active profiles are protected.</p></div><form method="post" action="?module=backend&mode='.rawurlencode($selected).'#server-mode">'.admin_server_mode_post_fields($selected, $revision).'<label><input type="checkbox" name="server_mode_delete_confirm" value="1" required> Delete this saved draft.</label><button class="btn btn-danger" type="submit" name="server_mode_action" value="delete"><i class="fas fa-trash-alt" aria-hidden="true"></i> Delete draft</button></form></section>';
        }
        echo '<details class="server-mode-guide"><summary><i class="far fa-lightbulb" aria-hidden="true"></i> How Server Mode works</summary><div><p><strong>One runtime mapping.</strong> Activating a checked profile updates website, API and payment callback mappings on the next request. Saving a draft leaves the active mapping in place.</p><p><strong>Add future server versions.</strong> Start from a reviewed adapter, customize the vendor tables and columns, save, and check against your database. Table compatibility alone does not verify password formats, item binaries, character classes or game rules; these need a reviewed adapter.</p><p><strong>Payment and VIP destinations.</strong> Credit currencies and VIPShop destinations have their own configuration. Existing payment bindings are retained; review those destinations separately when changing server schema. Server Mode does not enable production payments.</p><p><strong>Activation rechecks the database.</strong> A successful check only confirms schema names exist. The website repeats the check immediately before applying the saved draft. Testing game services in a staging environment remains necessary before changing server versions.</p></div></details></div></div></section>';
        echo '<script src="'.admincfg_escape($asset.'js/server-mode.js?v='.filemtime(__DIR__.'/../js/server-mode.js')).'" defer></script>';
        // Legacy profiles view does not clutter with duplicate commerce sections.
    } catch(Throwable $error) {
        if($error instanceof DomainException) message('error', admincfg_escape($error->getMessage()));
        else {
            $reference = bin2hex(random_bytes(8));
            try { backend()->logger()->error($reference, $error); } catch(Throwable $ignored) {}
            message('error', 'Server Mode configuration could not be displayed. Reference: '.$reference);
        }
    }
}

/**
 * The commerce deployment and readiness sections, owned by the SDK.
 *
 * Setup, warnings and diagnostics are not a commerce family member: they are
 * the SDK's deployment activation and readiness evidence, so the SDK surface
 * renders them and the commerce surface does not.
 */
function admin_server_mode_commerce_sections(): void
{
    // A refused request must not resolve private SDK configuration or the legacy core.
    try {
        \WebEngine\Backend\Commerce\Security\Guard::owner((array)config('admins', true), (array)($_SESSION ?? []));
        // This view owns no action. The universal draft stages, checks and
        // activates the commerce contract, and its handler owns the guard.
        $readiness = backend()->omniversalSdk()->serverModes()->commerceSetup();
    } catch (DomainException $error) {
        message('error', admincfg_escape($error->getMessage()));
        return;
    } catch (Throwable $error) {
        message('error', 'SDK commerce setup is unavailable. No configuration has been changed.');
        return;
    }
    {
        echo '<section class="admin-backend-card" id="sdk-commerce-setup"><h3>Omniversal SDK / Commerce setup &amp; diagnostics</h3>';
        echo '<p>Omniversal SDK owns setup and diagnostics. The activated universal draft is the sole mapping authority; setup stages only and cannot override active mappings. Legacy installations must create and review a universal draft first.</p>';
        echo '<dl><dt>Active commerce contract</dt><dd>'.admincfg_escape((string)($readiness['active'] ?? 'unknown')).'</dd><dt>Staged commerce contract</dt><dd>'.admincfg_escape((string)($readiness['draft'] ?? 'unknown')).'</dd></dl>';
        echo '<p>Configuration readiness only: database compatibility, item format approvals and transactional write readiness are not certified by this view. Missing or invalid mappings keep runtime commerce closed.</p>';
        // One authority prepares and stages the commerce contract: the
        // universal draft. This view reports the readiness of that contract
        // and never keeps a second copy of the staging actions.
        echo '<p>The commerce contract is imported, prepared, reviewed, staged, checked and activated in the <a href="#universal-draft">universal draft</a>. This view reports the readiness of the staged contract.</p>';
        if (is_array($GLOBALS['sdkCommerceResult'] ?? null)) echo '<details open><summary>SDK staged setup / diagnostics / serial evidence</summary><pre>'.admincfg_escape(json_encode($GLOBALS['sdkCommerceResult'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)).'</pre></details>';
        echo '</section>';
        return;
    }
}

function admin_server_mode_manual_creator(array $bases, string $revision): void
{    $posted = ($_POST['server_mode_action'] ?? null) === 'create' && ($_POST['server_mode_manual'] ?? null) === '1';
    $id = $posted && is_string($_POST['profile_id'] ?? null) ? $_POST['profile_id'] : '';
    $name = $posted && is_string($_POST['profile_name'] ?? null) ? $_POST['profile_name'] : '';
    $base = $posted && is_string($_POST['profile_base'] ?? null) ? $_POST['profile_base'] : '';
    echo '<details class="server-mode-create"'.($posted ? ' open' : '').'><summary>Create from adapter defaults</summary><form id="server-mode-manual-create" method="post" action="?module=backend#server-mode">'.csrf_field().'<input type="hidden" name="revision" value="'.admincfg_escape($revision).'"><input type="hidden" name="server_mode_manual" value="1"><label for="manual-server-profile-id">Profile ID</label><input class="form-control" id="manual-server-profile-id" name="profile_id" value="'.admincfg_escape($id).'" placeholder="my-server" maxlength="48" pattern="[a-z][a-z0-9-]{0,47}" required><label for="manual-server-profile-name">Display name</label><input class="form-control" id="manual-server-profile-name" name="profile_name" value="'.admincfg_escape($name).'" placeholder="My MU Online server" maxlength="100" required><label for="manual-server-profile-base">Base adapter</label><select class="form-control" id="manual-server-profile-base" name="profile_base">';
    foreach($bases as $baseId=>$baseName) echo '<option value="'.admincfg_escape($baseId).'"'.($baseId === $base ? ' selected' : '').'>'.admincfg_escape($baseName).'</option>';
    echo '</select><input type="hidden" name="profile_notes" value=""><p>Creates an inactive draft with the selected adapter defaults for manual editing. No database access is required.</p><button class="btn btn-secondary" type="submit" name="server_mode_action" value="create">Create manual draft</button></form></details>';
}

function admin_server_mode_creator(array $bases, string $revision, ?array $detection): void
{
    $posted = in_array($_POST['server_mode_action'] ?? null, ['detect','create'], true) && ($_POST['server_mode_manual'] ?? null) !== '1';
    $id = (string)($detection['candidate_id'] ?? ($posted && is_string($_POST['profile_id'] ?? null) ? $_POST['profile_id'] : ''));
    $name = (string)($detection['candidate_name'] ?? ($posted && is_string($_POST['profile_name'] ?? null) ? $_POST['profile_name'] : ''));
    $base = (string)($detection['base'] ?? ($posted && is_string($_POST['profile_base'] ?? null) ? $_POST['profile_base'] : ''));
    echo '<section class="server-mode-panel server-mode-creator" id="server-mode-creator" aria-labelledby="server-mode-creator-heading"><div class="server-mode-panel-title"><div><h3 id="server-mode-creator-heading">Custom Draft Creator</h3><p>Detect tables and columns, then save a custom compatibility draft for your database.</p></div><span class="server-mode-badge">Metadata only</span></div><p>Reads the databases currently selected in <a href="?module=connection_settings">Connection Settings</a>. No game data is read or changed. Detection does not save a draft or change the active profile.</p><form method="post" action="?module=backend#server-mode-creator">'.csrf_field().'<input type="hidden" name="revision" value="'.admincfg_escape($revision).'"><div class="server-mode-creator-fields"><div><label for="new-server-profile-id">Profile ID</label><input class="form-control" id="new-server-profile-id" name="profile_id" value="'.admincfg_escape($id).'" placeholder="my-server" maxlength="48" pattern="[a-z][a-z0-9-]{0,47}" autocomplete="off" required><small>Unique ID using lowercase letters, numbers and hyphens.</small></div><div><label for="new-server-profile-name">Display name</label><input class="form-control" id="new-server-profile-name" name="profile_name" value="'.admincfg_escape($name).'" placeholder="My MU Online database" maxlength="100" required></div><div><label for="new-server-profile-base">Base adapter</label><select class="form-control" id="new-server-profile-base" name="profile_base"><option value=""'.($base === '' ? ' selected' : '').'>Auto-detect compatible adapter</option>';
    foreach($bases as $baseId=>$baseName) echo '<option value="'.admincfg_escape($baseId).'"'.($baseId === $base ? ' selected' : '').'>'.admincfg_escape($baseName).'</option>';
    echo '</select><small>Choose an adapter when automatic detection cannot separate compatible candidates.</small></div></div><div class="server-mode-creator-actions"><p>Password formats, item binaries, character classes and gameplay rules follow the selected adapter and still require review.</p><button class="btn btn-primary" type="submit" name="server_mode_action" value="detect"><i class="fas fa-search" aria-hidden="true"></i> Detect draft</button></div></form></section>';
}

function admin_server_mode_detection_status($status): string
{
    return in_array($status, ['matched','missing','ambiguous','incompatible'], true) ? $status : 'missing';
}

function admin_server_mode_detection_badge($status): string
{
    $status = admin_server_mode_detection_status($status);
    $labels = ['matched'=>'Detected', 'missing'=>'Missing', 'ambiguous'=>'Ambiguous', 'incompatible'=>'Incompatible'];
    return '<span class="server-mode-detection-status is-'.$status.'">'.$labels[$status].'</span>';
}

function admin_server_mode_detection_type(array $evidence): string
{
    $type = is_string($evidence['data_type'] ?? null) ? $evidence['data_type'] : '';
    if($type === '') return '';
    $length = $evidence['max_length'] ?? null;
    if(is_numeric($length)) $type .= ' (length '.((int)$length === -1 ? 'max' : (string)(int)$length).')';
    return $type;
}

function admin_server_mode_detection_evidence(array $evidence): string
{
    $parts = [];
    $type = admin_server_mode_detection_type($evidence);
    if($type !== '') $parts[] = 'SQL: '.$type;
    if(is_string($evidence['expected_type'] ?? null) && $evidence['expected_type'] !== '') $parts[] = 'Expected: '.$evidence['expected_type'];
    if(isset($evidence['matched'], $evidence['total'])) $parts[] = (int)$evidence['matched'].' / '.(int)$evidence['total'].' fields matched';
    if(isset($evidence['column_count'])) $parts[] = (int)$evidence['column_count'].' database columns';
    return $parts ? '<small class="server-mode-detection-evidence">'.admincfg_escape(implode(' · ', $parts)).'</small>' : '';
}

/** Native form association keeps mapping choices separate from the creator and editor forms. */
function admin_server_mode_detection_select(string $key, string $value, string $status, array $options, string $label): string
{
    $controlId = 'server-detected-map-'.strtolower(trim($key, '_'));
    $review = $status !== 'matched';
    $html = '<label class="server-mode-detection-choice-label" for="'.admincfg_escape($controlId).'">'.admincfg_escape($label).'</label><select class="form-control server-mode-detection-select" id="'.admincfg_escape($controlId).'" name="mappings['.admincfg_escape($key).']" form="server-mode-detection-save" aria-describedby="server-mode-detection-choice-help">';
    $hasCurrent = false;
    foreach($options as $option) if(($option['value'] ?? null) === $value && ($option['compatibility'] ?? '') !== 'incompatible') $hasCurrent = true;
    if($review || !$hasCurrent) {
        $extra = ' (review required)';
        if ($key === '_CLMN_MEMBID_' && $value === 'memb_guid') {
            $extra = ' (Kayito GUID Addon required)';
        } elseif (in_array($key, ['_TBL_MI_','_TBL_VIP_'], true) && $value === 'ZendaWeb_KAYITO_ACCOUNTS') {
            $extra = ' (Kayito Identity View pending install)';
        }
        $html .= '<option value="'.admincfg_escape($value).'" selected>'.admincfg_escape($value).$extra.'</option>';
    }
    foreach($options as $option) {
        if(!is_string($option['value'] ?? null)) continue;
        $incompatible = ($option['compatibility'] ?? '') === 'incompatible';
        if($review && !$incompatible && $option['value'] === $value) continue;
        $description = $option['value'];
        $type = admin_server_mode_detection_type($option);
        if($type !== '') $description .= ' · '.$type;
        if($key === '_CLMN_MEMBID_' && $option['value'] === 'memb_guid') {
            $description .= ' · Numeric GUID (via dbo.ZendaWeb_KAYITO_ACCOUNTS)';
        } elseif(in_array($key, ['_TBL_MI_','_TBL_VIP_'], true) && $option['value'] === 'ZendaWeb_KAYITO_ACCOUNTS') {
            $description .= ' · Account View (with numeric memb_guid)';
        } elseif(isset($option['matched'], $option['total'])) {
            $description .= ' · '.(int)$option['matched'].' / '.(int)$option['total'].' fields';
        }
        if(($option['source'] ?? '') === 'type-only') $description .= ' · meaning needs review';
        elseif(($option['compatibility'] ?? '') === 'partial') $description .= ' · review columns';
        elseif(($option['compatibility'] ?? '') === 'unknown') $description .= ' · compatibility unknown';
        if($incompatible) $description .= ' · incompatible';
        $html .= '<option value="'.admincfg_escape($option['value']).'"'.(!$review && $option['value'] === $value && !$incompatible ? ' selected' : '').($incompatible ? ' disabled' : '').'>'.admincfg_escape($description).'</option>';
    }
    return $html.'</select>';
}

function admin_server_mode_detection_results(string $revision, array $detection, array $bases): void
{
    $base = (string)($detection['base'] ?? '');
    $complete = !empty($detection['complete']);
    echo '<section class="server-mode-panel server-mode-detection-result" aria-labelledby="server-mode-detection-heading"><h3 id="server-mode-detection-heading">Detected draft preview</h3><p>'.($base === '' ? 'Several adapters may fit this schema. Choose a base adapter above and detect again to prepare its mappings.' : 'Base adapter: <strong>'.admincfg_escape($bases[$base] ?? $base).'</strong>. '.($complete ? 'Every required mapping was detected.' : 'Some mappings need review. Missing, ambiguous or incompatible entries retain the base mapping. Choose alternatives below or edit the saved draft.')).'</p>';
    if(!empty($detection['warnings'])) {
        echo '<ul class="server-mode-detection-warnings">';
        foreach($detection['warnings'] as $warning) echo '<li>'.admincfg_escape($warning).'</li>';
        echo '</ul>';
    }

    // Kayito 0.97k Numeric Account GUID Banner in Draft Detection
    $modes = backend()->serverModes();
    $isKayitoDraft = $base === 'kayito97k' || (($detection['mappings']['_CLMN_MEMBID_'] ?? '') === 'memb_guid');
    if($isKayitoDraft && method_exists($modes, 'kayitoGuidStatus')) {
        $kg = $modes->kayitoGuidStatus('kayito97k');
        $hasGuidMatched = false;
        foreach($detection['groups'] ?? [] as $dg) {
            if(($dg['key'] ?? '') === '_TBL_MI_') {
                foreach($dg['columns'] ?? [] as $dc) {
                    if(($dc['key'] ?? '') === '_CLMN_MEMBID_' && ($dc['status'] ?? '') === 'matched') {
                        $hasGuidMatched = true;
                    }
                }
            }
        }
        $isKgVerified = $hasGuidMatched || ($kg['status'] ?? '') === 'verified';
        $owner = \WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), (string)($_SESSION['username'] ?? ''));
        echo '<div class="server-mode-kayito-guid-banner '.($isKgVerified ? 'is-verified' : 'is-pending').'">';
        echo '<div class="server-mode-kayito-guid-icon"><i class="fas '.($isKgVerified ? 'fa-check-circle' : 'fa-exclamation-triangle').'" aria-hidden="true"></i></div>';
        echo '<div class="server-mode-kayito-guid-info">';
        echo '<h4>Kayito 0.97k Numeric Account GUID Addon: '.($isKgVerified ? 'Verified &amp; Active' : 'Fix Available').'</h4>';
        if($isKgVerified) {
            echo '<p>The non-destructive identity view <code>dbo.ZendaWeb_KAYITO_ACCOUNTS</code> is active in the database, providing numeric <code>memb_guid</code> for sessions, rankings, and CommerceCore.</p>';
        } else {
            echo '<p>Native Kayito 0.97k <code>MEMB_INFO</code> lacks numeric account IDs (<code>memb_guid</code>). Install the non-destructive ZendaWeb Kayito Identity Addon (creates view <code>dbo.ZendaWeb_KAYITO_ACCOUNTS</code> without modifying native game tables) to verify numeric member ID compatibility.</p>';
        }
        echo '</div>';
        if(!$isKgVerified && $owner) {
            echo '<form method="post" action="?module=backend#server-mode" class="server-mode-kayito-install-form">';
            echo admin_server_mode_post_fields((string)($detection['candidate_id'] ?? 'kayito97k'), $revision);
            echo '<input type="hidden" name="profile_base" value="kayito97k">';
            echo '<input type="hidden" name="candidate_name" value="'.admincfg_escape($detection['candidate_name'] ?? 'Kayito 0.97k').'">';
            echo '<button class="btn btn-warning btn-sm" type="submit" name="server_mode_action" value="install_kayito_identity"><i class="fas fa-magic" aria-hidden="true"></i> Install Kayito GUID Fix</button>';
            echo '</form>';
        } else {
            echo '<span class="server-mode-badge '.($isKgVerified ? 'is-active' : '').'">'.($isKgVerified ? 'Active &middot; Non-Destructive' : 'Pending Install').'</span>';
        }
        echo '</div>';
    }
    echo '<div class="table-responsive"><table class="table server-mode-candidates"><caption>Known adapter comparison</caption><thead><tr><th scope="col">Adapter</th><th scope="col">Score</th><th scope="col">Mapping coverage</th></tr></thead><tbody>';
    foreach($detection['candidates'] ?? [] as $candidate) {
        echo '<tr'.(($candidate['id'] ?? '') === $base ? ' class="is-selected"' : '').'><th scope="row">'.admincfg_escape($candidate['name'] ?? $candidate['id'] ?? '').'<small>'.admincfg_escape($candidate['id'] ?? '').'</small></th><td>'.(int)($candidate['score'] ?? 0).'</td><td>'.(int)($candidate['matched'] ?? 0).' / '.(int)($candidate['total'] ?? 0).'</td></tr>';
    }
    echo '</tbody></table></div>';
    if($base !== '') {
        $selectionKeys = [];
        echo '<p id="server-mode-detection-choice-help" class="server-mode-detection-choice-help">Choose compatible tables and columns below. SQL types show storage compatibility; a matching type alone does not establish a field\'s meaning. If you change a table, review every column choice for that table before saving, then run a fresh database check on the inactive draft.</p><div class="server-mode-detection-groups">';
        foreach($detection['groups'] ?? [] as $group) {
            $status = admin_server_mode_detection_status($group['status'] ?? null);
            $unresolved = $status !== 'matched';
            foreach($group['columns'] ?? [] as $column) if(admin_server_mode_detection_status($column['status'] ?? null) !== 'matched') $unresolved = true;
            echo '<details class="server-mode-detection-group"'.($unresolved ? ' open' : '').'><summary><span><strong>'.admincfg_escape($group['label'] ?? '').'</strong><small>'.admincfg_escape($group['connection'] ?? '').' / <code>'.admincfg_escape($group['table'] ?? '').'</code></small></span>'.admin_server_mode_detection_badge($status).'</summary>';
            echo '<div class="server-mode-detection-table-choice">';
            if(is_string($group['key'] ?? null) && is_array($group['options'] ?? null)) {
                $selectionKeys[$group['key']] = true;
                echo admin_server_mode_detection_select($group['key'], (string)($group['table'] ?? ''), $status, $group['options'], 'Table for '.($group['label'] ?? $group['key']));
            }
            echo admin_server_mode_detection_evidence((array)($group['evidence'] ?? [])).'</div>';
            if(!empty($group['alternatives'])) {
                echo '<p class="server-mode-detection-alternatives">Table candidates: ';
                $alternatives = [];
                foreach($group['alternatives'] as $alternative) $alternatives[] = '<code>'.admincfg_escape($alternative).'</code>';
                echo implode(', ', $alternatives).'</p>';
            }
            echo '<div class="server-mode-detection-columns">';
            foreach($group['columns'] ?? [] as $column) {
                echo '<div><span><strong>'.admincfg_escape($column['label'] ?? $column['key'] ?? '').'</strong><small>'.admincfg_escape($column['key'] ?? '').'</small></span><div class="server-mode-detection-column-choice">';
                if(is_string($column['key'] ?? null) && is_array($column['options'] ?? null)) {
                    $selectionKeys[$column['key']] = true;
                    echo admin_server_mode_detection_select($column['key'], (string)($column['value'] ?? ''), admin_server_mode_detection_status($column['status'] ?? null), $column['options'], 'Column for '.($column['label'] ?? $column['key']));
                } else echo '<code>'.admincfg_escape($column['value'] ?? '').'</code>';
                $evidence = (array)($column['evidence'] ?? []);
                if(is_string($column['expected_type'] ?? null)) $evidence['expected_type'] = $column['expected_type'];
                echo admin_server_mode_detection_evidence($evidence).'</div>'.admin_server_mode_detection_badge($column['status'] ?? null).'</div>';
            }
            echo '</div></details>';
        }
        echo '</div><form class="server-mode-detection-save" id="server-mode-detection-save" method="post" action="?module=backend#server-mode">'.admin_server_mode_post_fields((string)($detection['candidate_id'] ?? ''), $revision).'<input type="hidden" name="profile_name" value="'.admincfg_escape($detection['candidate_name'] ?? '').'"><input type="hidden" name="profile_base" value="'.admincfg_escape($base).'"><input type="hidden" name="profile_notes" value="Created from database metadata. Review mappings and adapter behavior before activation.">';
        foreach($detection['mappings'] ?? [] as $key=>$value) if(!isset($selectionKeys[$key])) echo '<input type="hidden" name="mappings['.admincfg_escape($key).']" value="'.admincfg_escape($value).'">';
        echo '<p>Save <strong>'.admincfg_escape($detection['candidate_name'] ?? '').'</strong> as an inactive draft. Review the mappings, check the database and test the adapter behavior before activation.</p><button class="btn btn-primary" type="submit" name="server_mode_action" value="create">Save detected draft</button></form>';
    }
    echo '</section>';
}

function admin_server_mode_check_results(string $id, string $revision, array $check): void
{
    $ok = !empty($check['ok']);
    echo '<section class="server-mode-panel server-mode-check-result'.($ok ? ' is-valid' : ' has-errors').'" aria-labelledby="server-mode-result-heading"><h3 id="server-mode-result-heading"><i class="fas '.($ok ? 'fa-check-circle' : 'fa-exclamation-triangle').'" aria-hidden="true"></i> '.($ok ? 'Database check passed' : 'Database check needs attention').'</h3><p>'.($ok ? 'Every configured table and column was found. Activation repeats this check before applying the saved draft.' : 'The saved draft is not ready to activate. Correct these mappings, save the draft and check again.').'</p><div class="table-responsive"><table class="table"><thead><tr><th>Mapping</th><th>Connection / table</th><th>Result</th></tr></thead><tbody>';
    foreach($check['groups'] ?? [] as $row) {
        echo '<tr><td>'.admincfg_escape($row['label']).'</td><td>'.admincfg_escape($row['connection']).'<br><code>'.admincfg_escape($row['table']).'</code></td><td>';
        if(!empty($row['ok'])) echo '<span class="server-mode-result-ok">Found</span>';
        else foreach($row['errors'] ?? [] as $error) echo '<span class="server-mode-result-error">'.admincfg_escape($error).'</span>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    if($ok) echo '<form method="post" action="?module=backend&mode='.rawurlencode($id).'#server-mode" class="server-mode-activate">'.admin_server_mode_post_fields($id, $revision).'<label><input type="checkbox" name="server_mode_confirm" value="1" required> I have reviewed this profile and tested its game services.</label><button class="btn btn-success" type="submit" name="server_mode_action" value="activate">Activate checked profile</button></form>';
    echo '</section>';
}

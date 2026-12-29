<?php
/** Read-only SDK control-center presentation; no database discovery or task execution. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }

function admin_omnidragon_snapshot($kernel): array
{
    $empty=['available'=>false,'architecture'=>[],'family'=>['members'=>[]],'commerce'=>[]];
    if(!method_exists($kernel,'omniversalSdk'))return $empty;
    try {
        $sdk=$kernel->omniversalSdk();
        if(!$sdk instanceof \WebEngine\Backend\Omniversal\OmniversalSdkInterface)return $empty;
        return ['available'=>true,'architecture'=>$sdk->architecture(),'family'=>$sdk->family(),'commerce'=>admin_omnidragon_commerce_mode($kernel)];
    } catch(Throwable $error) {
        // Never render exception text: configuration/connection details may be sensitive.
        return $empty;
    }
}

/**
 * The commerce mode of the universal draft and of the active contract.
 *
 * The mode is a policy of the draft, so this reads the draft and never a
 * second store. A failure to read it is reported as unknown, never as safe:
 * the safe reading is the strict one, and it is never inferred from a failure.
 */
function admin_omnidragon_commerce_mode($kernel): array
{
    $modes=['draft'=>null,'active'=>null,'revision'=>'','draft_present'=>false,'toggles'=>[],'readiness'=>[]];
    if(!method_exists($kernel,'autoDraft'))return $modes;
    try {
        $runtime=$kernel->autoDraft();
        $modes=$runtime->commerceModes();
        $modes['revision']=(string)$runtime->revision();
        $stored=(array)($kernel->config()->json('webengine')['game_autodraft']??[]);
        $modes['draft_present']=is_array($stored['draft']??null);
        // The commerce enablement the owner can reach, taken from the contract
        // that serves the runtime.
        $active=$stored['active']??null;
        $commerce=is_array($active)&&is_array($active['commerce']??null)?$active['commerce']:null;
        $modes['toggles']=[
            'enabled'=>(bool)($commerce['enabled']??false),
            'subsystems'=>is_array($commerce['subsystems']??null)?$commerce['subsystems']:[],
        ];
        // The checklist: what the deployment still needs before every commerce
        // surface can serve, and where to go for it.
        if(method_exists($kernel,'services')&&$kernel->services()->has('commerce.readiness')){
            $readiness=$kernel->services()->get('commerce.readiness');
            if(method_exists($readiness,'inspect'))$modes['readiness']=$readiness->inspect();
        }
    } catch(Throwable $error) {
        return ['draft'=>null,'active'=>null,'revision'=>'','draft_present'=>false,'toggles'=>[],'readiness'=>[]];
    }
    return $modes;
}

function admin_omnidragon_render(array $snapshot,string $base): void
{
    $e=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
    echo '<section class="admin-backend-card omni-mission"><span class="admin-backend-kicker">OmniDragon / Omniversal SDK</span><h2>One coordinator. Clear boundaries.</h2><p>OmniDragon is the parent platform. The Omniversal SDK is its single mechanism authority: every working mechanism of the website is reached through one contract, and every interface of the website reaches it the same way. Permissions and transaction rules remain authoritative.</p><div class="omni-flow"><span>Website request</span><span aria-hidden="true">&rarr;</span><strong>OmniDragon</strong><span aria-hidden="true">&rarr;</span><span>Omniversal SDK</span><span aria-hidden="true">&rarr;</span><span>Mechanism</span><span aria-hidden="true">&rarr;</span><span>Guarded workflow</span></div></section>';
    if(!$snapshot['available']) {
        echo '<div class="alert alert-warning" role="status">SDK composition unavailable. No readiness or control claims can be made. Existing configuration tools remain available; no database probe was attempted by this overview.</div>';
        return;
    }
    $architecture=$snapshot['architecture'];$members=$snapshot['family']['members']??[];
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Architecture responsibilities</h3><p>Replacement targets are not claims of completed migration.</p></div><ul class="omni-boundaries">';
    foreach($architecture['components']??[] as $component){
        echo '<li><strong>'.$e($component['name']).'</strong> &mdash; '.$e(isset($component['replaces'])?'Replaces '.$component['replaces']:implode(', ',$component['responsibilities']??[])).' <span class="admin-backend-badge is-warn">'.$e($component['migration']).'</span></li>';
    }
    echo '</ul></section>';
    $configured=0;
    foreach($architecture['gateways']??[] as $gateway)if(!empty($gateway['configured']))++$configured;
    $enabled=count(array_filter($members,static function(array $member):bool{return !empty($member['enabled']);}));
    echo '<div class="omni-metrics">';
    foreach([['SDK contract',(string)($architecture['contract_version']??'Unknown'),'Composition version, not live readiness'],['Website mechanisms',(string)$configured,'One contract per mechanism; factories supplied, not health checks'],['Backend family',(string)count($members),$enabled.' active; registered members are always active'],['Site-wide isolation','Incomplete','Legacy workflows still require migration']] as [$label,$value,$detail]){
        echo '<div class="admin-backend-status-card"><span class="admin-backend-kicker">'.$e($label).'</span><strong class="omni-metric-value">'.$e($value).'</strong><p class="admin-backend-sub">'.$e($detail).'</p></div>';
    }
    echo '</div><div class="omni-columns"><section class="admin-backend-card"><div class="admin-backend-card-header"><h3>SDK mechanisms</h3><p>Every working mechanism of the website is reached through this one contract. Request-local composition evidence only: inspection does not resolve these gateways.</p></div><div class="table-responsive"><table class="table"><thead><tr><th>Mechanism</th><th>Configuration</th><th>Instance</th></tr></thead><tbody>';
    $labels=['data'=>'Mapped data','connection_history'=>'Connection history','game_data'=>'Game storage','world_data'=>'World data','commands'=>'API commands','tasks'=>'Tasks & administration','api_policy'=>'API policy','overview_counts'=>'Overview counts','overview_directory'=>'Overview directory','player_storage'=>'Player storage','player_directory'=>'Player directory','player_moderation'=>'Player moderation','player_currency_adjustment'=>'Currency adjustment','player_editor'=>'Player editor','player_visual'=>'Player visual workspace','player_currency_directory'=>'Currency directory','currency_definitions'=>'Currency definitions','schema_catalog'=>'Schema catalogue','vip_settings'=>'VIP settings','news_settings'=>'News settings','download_settings'=>'Download settings','ranking_settings'=>'Ranking settings','email_settings'=>'Email settings','website_settings'=>'Website settings','accounts'=>'Accounts','characters'=>'Characters','commerce'=>'Commerce','events'=>'Events','guilds'=>'Guilds','lottery'=>'Lottery','social_sharing'=>'Social sharing','discord'=>'Discord linking'];
    foreach($architecture['gateways']??[] as $id=>$gateway){
        echo '<tr><td>'.$e($labels[$id]??$id).'</td><td><span class="admin-backend-badge '.(!empty($gateway['configured'])?'is-info':'is-warn').'">'.(!empty($gateway['configured'])?'Configured':'Not configured').'</span></td><td>'.(!empty($gateway['resolved'])?'Resolved this request':'Lazy / not resolved').'</td></tr>';
    }
    echo '</tbody></table></div></section><section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Control boundaries</h3><p>Central coordination is not unrestricted privilege or a PHP sandbox.</p></div><ul class="omni-boundaries"><li>Production API dispatch passes through the SDK command gateway and existing authorization guard.</li><li>Automatic scheduling and task administration share the SDK-owned task service.</li><li>Migrated Commerce persistence retains caller-owned transactions, locks and audit requirements.</li></ul><h4>Migration still required</h4><ul class="omni-boundaries">';
    $boundaries=['legacy_page_commands'=>'Legacy page commands','task_body_sql'=>'SQL inside task bodies','legacy_completion_helpers'=>'Legacy task-completion helpers','payment_callbacks'=>'Payment callback execution paths','installer_flows'=>'Installer flows','residual_direct_persistence'=>'Remaining direct persistence'];
    foreach($architecture['remaining_boundaries']??[] as $boundary)echo '<li>'.$e($boundaries[$boundary]??$boundary).'</li>';
    echo '</ul><p class="admin-backend-sub">Configured and registered do not mean healthy, authorized, or fully SDK-isolated. Payment signatures and offline-account checks are never replaced by this dashboard.</p></section></div>';
    admin_omnidragon_commerce_mode_card($snapshot['commerce']??[],$base);
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>OmniDragon Family</h3><p>Live registry snapshot, not a database probe. Reading this roster does not boot modules or register handlers.</p></div><div class="table-responsive"><table class="table"><thead><tr><th>Family member</th><th>Availability</th><th>Registration</th><th>Dependencies</th></tr></thead><tbody>';
    foreach($members as $member){
        echo '<tr><td><strong>'.$e($member['name']).'</strong><br><code>'.$e($member['id']).'</code></td><td>'.(!empty($member['required'])?'Required / ': '').(!empty($member['enabled'])?'Enabled':'Disabled').'</td><td>'.(!empty($member['registered'])?'Registered this kernel':'Not registered this kernel').'</td><td>'.$e(implode(', ',$member['depends']??[])?:'None').'</td></tr>';
    }
    if(!$members)echo '<tr><td colspan="4">No backend modules are registered in this registry.</td></tr>';
    echo '</tbody></table></div><a class="btn btn-sm btn-outline-info" href="'.$e($base.'&tab=modules').'">Open the family roster</a></section>';
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Operational workspaces</h3><p>These tools keep their own authorization and safety rules. Opening a link does not certify SDK isolation.</p></div><div class="omni-tools">';
    foreach(['cronmanager'=>['Tasks','Schedule, retry and administer deployed jobs'],'cachemanager'=>['Cache','Manage cached website snapshots'],'backend_commerce'=>['Commerce operations','Catalog, delivery and transaction tools'],'players'=>['Player manager','Account and character administration']] as $module=>[$label,$description]){
        if(!function_exists('admincp_base'))continue;
        if(function_exists('admincp_allowed')&&!admincp_allowed($module))continue;
        echo '<a href="'.$e(admincp_base($module)).'"><strong>'.$e($label).'</strong><span>'.$e($description).'</span></a>';
    }
    echo '</div></section>';
}

/**
 * The commerce readiness checklist of this deployment.
 *
 * Every line is a fact the platform owns: the activated draft, the contract,
 * the measurement the authority published, the trusted approvals. A line that
 * says "to review" is a fact the checklist cannot see - it lives in the
 * deployment database - and it names the page that proves it. The checklist
 * reads configuration only, so this overview still opens no database.
 */
function admin_omnidragon_commerce_readiness_card(array $rows): void
{
    if(!$rows)return;
    $e=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
    $readiness=\WebEngine\Backend\Omniversal\Commerce\CommerceReadiness::class;
    $classes=[$readiness::READY=>'is-ok',$readiness::NEEDED=>'is-warn',$readiness::REVIEW=>'is-info'];
    $states=[$readiness::READY=>'Ready',$readiness::NEEDED=>'Action needed',$readiness::REVIEW=>'To review'];
    $ready=0;$total=0;
    foreach($rows as $row){$total++;if((string)($row['state']??'')===$readiness::READY)$ready++;}
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Commerce readiness</h3><p>What this deployment still needs before the Webshop, the Item Market, the Workshop and the warehouse surfaces can serve. '.$ready.' of '.$total.' lines are ready. Configuration and the published measurement only: this checklist never opens a database.</p></div><div class="table-responsive"><table class="table"><thead><tr><th>Line</th><th>State</th><th>What is true</th><th>Where to go</th></tr></thead><tbody>';
    foreach($rows as $row){
        $state=(string)($row['state']??'');
        $action=(string)($row['action']??'');
        echo '<tr><td><strong>'.$e($row['label']??'').'</strong></td>';
        echo '<td><span class="admin-backend-badge '.($classes[$state]??'is-info').'">'.$e($states[$state]??'To review').'</span></td>';
        echo '<td>'.$e($row['detail']??'').'</td>';
        echo '<td>'.($action!==''?$e($action):'<span class="admin-backend-sub">Nothing to do</span>').'</td></tr>';
    }
    echo '</tbody></table></div></section>';
}

/**
 * The commerce mode of the universal draft, and the owner's choice.
 *
 * The mode is a policy of the draft, so it is recorded there and nowhere else.
 * The card states what each mode allows and what it still refuses, because a
 * mode that is only a label would be a switch nobody can reason about.
 */
function admin_omnidragon_commerce_mode_card(array $commerce,string $base): void
{
    $e=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
    // The checklist comes first: it says what the deployment still needs,
    // and the mode card below is one of the places it sends the operator.
    admin_omnidragon_commerce_readiness_card($commerce['readiness']??[]);
    $safe=\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE;
    $unsafe=\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE;
    $active=$commerce['active']??null;
    $draft=$commerce['draft']??null;
    $label=static function(?string $mode):string{
        if($mode===null)return 'Not configured';
        return $mode===\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE?'Unsafe':'Safe';
    };
    echo '<section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Commerce mode</h3><p>The mode is a policy of the universal draft. Safe mode requires the reviewed evidence; unsafe mode is the owner accepting the two approvals the platform refuses to infer. The schema, the offline-account proof, the byte layout and the transaction rules apply in both modes.</p></div>';
    echo '<div class="omni-metrics"><div class="admin-backend-status-card"><span class="admin-backend-kicker">Active contract</span><strong class="omni-metric-value">'.$e($label($active)).'</strong><p class="admin-backend-sub">The contract the runtime serves</p></div><div class="admin-backend-status-card"><span class="admin-backend-kicker">Staged draft</span><strong class="omni-metric-value">'.$e($label($draft)).'</strong><p class="admin-backend-sub">The contract the next activation will serve</p></div></div>';
    if(empty($commerce['draft_present'])) {
        echo '<div class="alert alert-info" role="status">There is no universal draft yet, so there is no contract to carry a mode. Create the draft first: the mode belongs to the draft, and it travels with it into the active contract.</div></div>';
        return;
    }
    $describes=[
        $safe=>\WebEngine\Backend\Omniversal\Commerce\CommerceMode::describe(['commerce_mode'=>['mode'=>$safe,'evidence'=>'']]),
        $unsafe=>\WebEngine\Backend\Omniversal\Commerce\CommerceMode::describe(['commerce_mode'=>['mode'=>$unsafe,'evidence'=>'']]),
    ];
    echo '<div class="omni-columns"><section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Safe mode</h3><p>Every approval has to be proven.</p></div><ul class="omni-boundaries">';
    foreach($describes[$safe]['allows'] as $item)echo '<li>'.$e($item).'</li>';
    foreach($describes[$safe]['refuses'] as $item)echo '<li>'.$e($item).'</li>';
    echo '</ul></section><section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Unsafe mode</h3><p>The owner accepts the risk instead of proving it.</p></div><ul class="omni-boundaries">';
    foreach($describes[$unsafe]['allows'] as $item)echo '<li>'.$e($item).'</li>';
    foreach($describes[$unsafe]['refuses'] as $item)echo '<li>'.$e($item).'</li>';
    echo '</ul></section></div>';
    echo '<form method="post" action="'.$e($base).'">'.csrf_field().'<input type="hidden" name="commerce_mode_action" value="1"><input type="hidden" name="commerce_complete" value="1"><input type="hidden" name="revision" value="'.$e((string)($commerce['revision']??'')).'">';
    echo '<label for="omni-commerce-mode">Commerce mode</label><select class="form-control" id="omni-commerce-mode" name="commerce_mode">';
    echo '<option value="safe"'.($active===$unsafe?'':' selected').'>Safe mode — every approval must be proven</option>';
    echo '<option value="unsafe"'.($active===$unsafe?' selected':'').'>Unsafe mode — the owner accepts the unreviewed item format and serial allocator</option>';
    echo '</select>';
    echo '<label for="omni-commerce-mode-evidence">Why unsafe mode is accepted</label><textarea class="form-control" id="omni-commerce-mode-evidence" name="commerce_mode_evidence" rows="3" maxlength="2000" placeholder="Required for unsafe mode: what is accepted, and by whom."></textarea>';
    // The commerce enablement belongs to the draft too: the Webshop, the Item
    // Market and the Workshop stay closed while it is off, and the owner has
    // to be able to turn them on.
    $toggles=$commerce['toggles']??[];
    echo '<label><input type="checkbox" name="commerce_enabled" value="1"'.(!empty($toggles['enabled'])?' checked':'').'> Enable commerce — the Webshop, the Item Market, the Workshop and the warehouse surfaces</label>';
    echo '<label><input type="checkbox" name="commerce_subsystem_storage" value="1"'.(!empty($toggles['subsystems']['storage'])?' checked':'').'> Storage and economy operations</label>';
    echo '<label><input type="checkbox" name="commerce_subsystem_recipes" value="1"'.(!empty($toggles['subsystems']['recipes'])?' checked':'').'> Workshop recipes</label>';
    echo '<p class="admin-backend-sub">One submission records the mode and the switches in the staged draft and in the active contract, so they are in force immediately and survive the next activation. Unsafe mode is what allows the item serial generator to run without a reviewed allocator contract; every other check — the offline-account proof, the byte layout, the 2D packing and the transaction rules — still applies.</p>';
    echo '<label><input type="checkbox" name="commerce_mode_confirm" value="1"> I am the website owner and I accept this mode and these switches.</label>';
    echo '<button class="btn btn-primary" type="submit">Apply commerce mode and switches</button></form></section>';
}
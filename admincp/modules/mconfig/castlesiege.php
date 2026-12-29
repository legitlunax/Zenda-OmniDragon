<?php
if (!defined('access') || access !== 'admincp') return;
require_once dirname(__DIR__,2).'/inc/module-config.php';
use WebEngine\Backend\CastleSiege\Copy;
use WebEngine\Backend\CastleSiege\Rules;
use WebEngine\Backend\CastleSiege\Settings;
use WebEngine\Backend\Security\AdminPolicy;

if (!AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username'] ?? ''))) { message('error','Access denied.'); return; }
$csAdminError = null;
try {
    $csAdminPages = [
        'siege_registration_page'=>Rules::integer($_GET['siege_registration_page'] ?? 1,'registration page',1,42949669),
        'siege_history_page'=>Rules::integer($_GET['siege_history_page'] ?? 1,'history page',1,42949669),
        'siege_audit_page'=>Rules::integer($_GET['siege_audit_page'] ?? 1,'administration history page',1,42949669),
    ];
    $csAdminService = backend()->services()->get('castle.siege');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try { admincp_require_post(); }
        catch (Exception $error) { throw new DomainException('Invalid request token. Reload this page and submit the form again.'); }
        $csAction = $_POST['siege_action'] ?? null;
        $csActor = (string)$_SESSION['username'];
        if ($csAction === 'configure') {
            $csInput = $_POST;
            foreach (array_keys(Settings::defaults()) as $settingKey) {
                if (!in_array($settingKey,['member_rewards','master_rewards'],true) && !array_key_exists($settingKey,$csInput)) {
                    throw new DomainException('The Castle Siege submission is incomplete. Reload the page and submit all settings again.');
                }
            }
            foreach (['member_rewards','master_rewards'] as $rewardKey) {
                $rows = $_POST[$rewardKey] ?? null;
                $expected = Rules::integer($_POST[$rewardKey.'_expected_count'] ?? null,'reward row count',1,2147483647);
                if (!is_array($rows) || count($rows) !== $expected || array_keys($rows) !== range(0,count($rows)-1)) {
                    throw new DomainException('The reward submission is incomplete. No settings were saved. Reload the page and try again.');
                }
                $csInput[$rewardKey] = [];
                foreach ($rows as $row) {
                    if (!is_array($row) || !is_string($row['kind'] ?? null)) throw new DomainException('Invalid Castle Siege reward.');
                    if ($row['kind'] === '') continue;
                    foreach ($row['kind'] === 'vip' ? ['level','days'] : ['amount'] as $requiredField) {
                        if (!isset($row[$requiredField]) || !is_scalar($row[$requiredField])) throw new DomainException('The reward submission is incomplete. No settings were saved.');
                    }
                    $csInput[$rewardKey][] = $row['kind'] === 'vip'
                        ? ['type'=>'vip','level'=>$row['level'] ?? null,'days'=>$row['days'] ?? null]
                        : ['type'=>'currency','reference'=>$row['kind'],'amount'=>$row['amount'] ?? null];
                }
            }
            unset($csInput['member_rewards_json'],$csInput['master_rewards_json']);
            $csAdminService->configure($csInput,$csActor);
            $_SESSION['castle_siege_admin_warnings']=$csAdminService->warnings();
            $csNotice = 'Castle Siege settings saved. The game server event configuration is unchanged.';
        } elseif ($csAction === 'synchronize') {
            $csAdminService->synchronize($csActor);
            $csNotice = 'Native Castle Siege state synchronized. Rewards are created only for a verified result.';
        } elseif ($csAction === 'review') {
            $csAdminService->reviewRegistration(
                Rules::integer($_POST['registration_id'] ?? null,'registration ID',1,2147483647),
                admincfg_choice($_POST['status'] ?? null,'registration decision',['approved','rejected']),
                admincfg_text($_POST['note'] ?? '','Review note',1000,false),$csActor
            );
            $csNotice = 'Website registration request reviewed. In-game registration is unchanged.';
        } else throw new DomainException('Select a valid Castle Siege action.');
        $_SESSION['castle_siege_admin_flash'] = $csNotice;
        header('Location: '.admincp_base('modules_manager&config=castlesiege'),true,303);
        exit;
    }
    $csAdminView = $csAdminService->adminView($csAdminPages['siege_registration_page'],$csAdminPages['siege_history_page'],$csAdminPages['siege_audit_page']);
} catch (DomainException $error) { $csAdminError = $error->getMessage(); }
catch (Throwable $error) {
    $reference = \WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','admin','CASTLE_SIEGE_ADMIN_FAILED');
    $csAdminError = 'Castle Siege administration is temporarily unavailable. Reference: '.$reference;
}
if (isset($_SESSION['castle_siege_admin_flash'])) { message('success',admincp_e($_SESSION['castle_siege_admin_flash'])); unset($_SESSION['castle_siege_admin_flash']); }
foreach ($_SESSION['castle_siege_admin_warnings'] ?? [] as $warning) message('warning',admincp_e($warning));
unset($_SESSION['castle_siege_admin_warnings']);
if ($csAdminError !== null) message('error',admincp_e($csAdminError));
if (!isset($csAdminView) && isset($csAdminService)) try { $csAdminView=$csAdminService->adminView($csAdminPages['siege_registration_page'],$csAdminPages['siege_history_page'],$csAdminPages['siege_audit_page']); }
catch (Throwable $error) { /* The original diagnostic already describes the unavailable action. */ }
if (!isset($csAdminView)) return;
$csConfig = $csAdminView['settings'];
$csSupport = (array)($csAdminView['support'] ?? []);
foreach ($csSupport['diagnostics'] ?? [] as $diagnostic) message('warning',admincp_e($diagnostic));
$csDays = ['0'=>'Sunday','1'=>'Monday','2'=>'Tuesday','3'=>'Wednesday','4'=>'Thursday','5'=>'Friday','6'=>'Saturday'];
$csTimezones = array_combine(DateTimeZone::listIdentifiers(),DateTimeZone::listIdentifiers());
$csCurrencies = (array)($csAdminView['choices']['currency'] ?? []);
$csVips = (array)($csAdminView['choices']['vip'] ?? []);
$csRewardChoices = [''=>'No reward'] + $csCurrencies + ($csVips ? ['vip'=>'VIP membership'] : []);
$csRoleRows = [];
foreach (['member_rewards','master_rewards'] as $roleKey) $csRoleRows[$roleKey] = $csConfig[$roleKey] ? array_values($csConfig[$roleKey]) : [[]];
$csRenderReward = static function(string $roleKey,string $index,array $reward) use ($csRewardChoices,$csVips): void {
    $prefix=$roleKey.'['.$index.']';$id='siege-'.$roleKey.'-'.$index.'-';$kind=($reward['type'] ?? '')==='vip'?'vip':($reward['reference'] ?? '');
    $choices=$csRewardChoices;if($kind!==''&&!array_key_exists($kind,$choices))$choices[$kind]='Saved reward: '.Copy::rewardLabel($reward);
    $vips=$csVips;$level=(string)($reward['level'] ?? array_key_first($vips) ?? '');if($level!==''&&!array_key_exists($level,$vips))$vips[$level]='Saved VIP tier '.$level;
    echo '<section class="siege-reward-row" data-siege-reward><header><h4>Reward <span data-reward-number>'.(ctype_digit($index)?(int)$index+1:1).'</span></h4><button type="button" class="btn btn-sm btn-outline-danger" data-siege-remove-reward>Remove reward</button></header><div class="admin-config-grid">';
    echo '<div class="admin-config-field"><label data-siege-label="kind" for="'.admincp_e($id.'kind').'">Reward</label><select class="form-select form-control" name="'.admincp_e($prefix.'[kind]').'" id="'.admincp_e($id.'kind').'" data-siege-field="kind">';
    foreach($choices as $value=>$label)echo '<option value="'.admincp_e($value).'"'.((string)$value===$kind?' selected':'').'>'.admincp_e($label).'</option>';echo '</select></div>';
    echo '<div class="admin-config-field" data-siege-currency-field><label data-siege-label="amount" for="'.admincp_e($id.'amount').'">Currency amount</label><input class="form-control" type="number" data-siege-field="amount" id="'.admincp_e($id.'amount').'" name="'.admincp_e($prefix.'[amount]').'" value="'.admincp_e($reward['amount'] ?? 100).'" min="1" max="2000000000"></div>';
    echo '<div class="admin-config-field" data-siege-vip-field><label data-siege-label="level" for="'.admincp_e($id.'level').'">VIP tier</label><select class="form-select form-control" name="'.admincp_e($prefix.'[level]').'" id="'.admincp_e($id.'level').'" data-siege-field="level"><option value="">Select a VIP tier</option>';
    foreach($vips as $value=>$label)echo '<option value="'.admincp_e($value).'"'.((string)$value===$level?' selected':'').'>'.admincp_e($label).'</option>';echo '</select></div>';
    echo '<div class="admin-config-field" data-siege-vip-field><label data-siege-label="days" for="'.admincp_e($id.'days').'">VIP days</label><input class="form-control" type="number" data-siege-field="days" id="'.admincp_e($id.'days').'" name="'.admincp_e($prefix.'[days]').'" value="'.admincp_e($reward['days'] ?? 30).'" min="1" max="3650"></div>';
    echo '</div></section>';
};
$csTimeControl = static function(string $name,string $value): string { return '<input type="time" class="form-control" id="'.admincp_e($name).'" name="'.admincp_e($name).'" value="'.admincp_e($value).'" step="60" required>'; };
$csAdminDate = static function($timestamp) use ($csConfig): string { return Copy::date($timestamp,$csConfig['timezone']); };
$csAdminStatus = static function(string $state): string {
    return ['observing'=>'Observing native state','prepared'=>'Selected participants captured','frozen'=>'Pre-battle evidence frozen','ending'=>'Waiting for stable native result','verified'=>'Verified winner','unverified'=>'Result could not be verified','conflict'=>'Conflicting native observations','pending'=>'Pending review','approved'=>'Approved on website','rejected'=>'Rejected on website','available'=>'Available','claimed'=>'Claimed'][$state] ?? $state;
};
$csReviewSelect = static function(int $registrationId): string {
    return str_replace('id="status"','id="siege-registration-status-'.$registrationId.'"',admincfg_select('status',['approved'=>'Approve website request','rejected'=>'Reject website request'],'approved',false));
};
$csPaginationKeys = ['registration_pagination'=>'siege_registration_page','history_pagination'=>'siege_history_page','audit_pagination'=>'siege_audit_page'];
foreach ($csPaginationKeys as $paginationKey=>$queryKey) if (isset($csAdminView[$paginationKey]['page'])) $csAdminPages[$queryKey]=(int)$csAdminView[$paginationKey]['page'];
$csRenderPages = static function(string $paginationKey,string $label) use ($csAdminView,$csPaginationKeys,$csAdminPages): void {
    $pagination=$csAdminView[$paginationKey] ?? ['page'=>1,'pages'=>1,'total'=>0];$page=(int)$pagination['page'];$pages=(int)$pagination['pages'];
    if ($pages <= 1) return;
    $link=static function(int $target) use ($paginationKey,$csPaginationKeys,$csAdminPages): string {
        $query=$csAdminPages;$query[$csPaginationKeys[$paginationKey]]=$target;
        return admincp_base('modules_manager&config=castlesiege').'&'.http_build_query($query);
    };
    echo '<nav class="siege-admin-pagination" aria-label="'.admincp_e($label).'">';
    if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" rel="prev" href="'.admincp_e($link($page-1)).'">Previous</a>';
    echo '<span>Page '.$page.' of '.$pages.' · '.(int)$pagination['total'].' records</span>';
    if($page<$pages)echo '<a class="btn btn-sm btn-outline-secondary" rel="next" href="'.admincp_e($link($page+1)).'">Next</a>';
    echo '</nav>';
};
?>
<section class="card admin-config-card"><div class="card-body"><h2>Integration status</h2><div class="admin-config-grid"><div><strong>Native Castle Siege tables</strong><p><?php echo !empty($csSupport['native_ready']) ? 'Available: owners and participants are read from the game database.' : 'Unavailable: verify the selected server profile and Castle Siege tables.'; ?></p></div><div><strong>Website history and claim ledger</strong><p><?php echo !empty($csSupport['ledger_ready']) ? 'Installed: verified winners, account claims and administration history can be recorded.' : 'Installation required: native information can be displayed, but website registrations, verified reward claims and history remain unavailable.'; ?></p></div></div><p>The website does not change the emulator schedule, taxes, ownership or registration tables. Match the website schedule to the game server so observations can be verified.</p><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="siege_action" value="synchronize"><button class="btn btn-outline-primary" type="submit"<?php echo empty($csSupport['native_ready']) || empty($csSupport['ledger_ready']) ? ' disabled' : ''; ?>>Synchronize native state now</button></form></div></section>
<?php $csObservation=(array)($csAdminView['observation']??[]); ?>
<section class="card admin-config-card" data-siege-observer><div class="card-body"><h2>Result observer</h2>
    <p><strong><?php echo admincp_e(['current'=>'Recent observation','stale'=>'Observation is more than three minutes old','not_observed'=>'No observation for the current native cycle'][$csObservation['status']??'not_observed']); ?></strong> · <?php echo admincp_e($csAdminDate($csObservation['last_seen']??null)); ?></p>
    <p>Website visits run the existing scheduler, so quiet traffic can leave gaps. For reliable results and prize snapshots, schedule the existing CLI observer every minute on the website host:</p>
    <pre>php dev/tools/castlesiege-sync.php --run</pre><p>Set the task's working directory to the website installation and use the full path to PHP. This command records website evidence; it does not deliver prizes. Creating an operating-system task is a separate setup action.</p>
    <?php if(!empty($csObservation['roster_error'])): ?><p class="text-warning"><?php echo admincp_e($csObservation['roster_error']); ?></p><?php endif; ?>
    <?php if(!empty($csObservation['result_review_required'])): ?><p class="text-warning">Native result changed after verification. The recorded victory is retained; unclaimed prizes are blocked for review.</p><?php endif; ?>
</div></section>
<form method="post" data-castle-siege-editor><?php echo csrf_field(); ?><input type="hidden" name="siege_action" value="configure">
    <?php foreach ($csRoleRows as $roleKey=>$roleRows): ?><input type="hidden" name="<?php echo admincp_e($roleKey.'_expected_count'); ?>" value="<?php echo count($roleRows); ?>" data-siege-expected-count="<?php echo admincp_e($roleKey); ?>"><?php endforeach; ?>
    <section class="card admin-config-card"><div class="card-body"><h2>Availability and server</h2><div class="admin-config-grid">
        <?php echo admincfg_field('active','Castle Siege module','Show Castle Siege in Rankings and the guild panel.',admincfg_select('active',['1'=>'Enabled','0'=>'Disabled'],$csConfig['active']?'1':'0',false)); ?>
        <?php echo admincfg_field('rewards_enabled','Reward claims','Enable rewards for newly observed events and claims. Disabling rewards blocks delivery. Verified event rewards keep their saved configuration.',admincfg_select('rewards_enabled',['1'=>'Enabled','0'=>'Disabled'],$csConfig['rewards_enabled']?'1':'0',false)); ?>
        <?php echo admincfg_field('map_group','Game server map group','Read the actual Castle Siege data for this existing server group.',admincfg_input('map_group',$csConfig['map_group'],'number',['min'=>0,'max'=>32767,'required'=>true])); ?>
        <?php echo admincfg_field('timezone','Event timezone','Use the game server event timezone. Times below are interpreted in this zone.',admincfg_select('timezone',$csTimezones,$csConfig['timezone'],false)); ?>
        <?php echo admincfg_field('show_widget','Website widget','Enable the existing Castle Siege widget.',admincfg_select('show_widget',['1'=>'Enabled','0'=>'Disabled'],$csConfig['show_widget']?'1':'0',false)); ?>
        <?php echo admincfg_field('website_requests_enabled','Optional website applications','Staff review only. Players must still register through the Guardsman NPC in game.',admincfg_select('website_requests_enabled',['1'=>'Enabled','0'=>'Disabled'],$csConfig['website_requests_enabled']?'1':'0',false)); ?>
    </div></div></section>
    <section class="card admin-config-card"><div class="card-body"><h2>Battle and registration schedule</h2><p>This is the website calendar and verification window. Configure the same times in your emulator separately. Website requests never replace in-game registration.</p><div class="admin-config-grid">
        <?php echo admincfg_field('battle_day','Battle weekday','',admincfg_select('battle_day',$csDays,$csConfig['battle_day'],false)); ?>
        <?php echo admincfg_field('battle_cycle_week','Battle week in native cycle','0 = first matching weekday; 1 = the following week. Match the emulator for cycles longer than seven days.',admincfg_input('battle_cycle_week',$csConfig['battle_cycle_week'],'number',['min'=>0,'max'=>52,'required'=>true])); ?>
        <?php echo admincfg_field('battle_time','Battle starts at','',$csTimeControl('battle_time',$csConfig['battle_time'])); ?>
        <?php echo admincfg_field('battle_duration_minutes','Battle duration in minutes','',admincfg_input('battle_duration_minutes',$csConfig['battle_duration_minutes'],'number',['min'=>1,'max'=>1440,'required'=>true])); ?>
        <?php echo admincfg_field('registration_start_day','Registration opens on','',admincfg_select('registration_start_day',$csDays,$csConfig['registration_start_day'],false)); ?>
        <?php echo admincfg_field('registration_start_week','Registration opening week','0 = first matching weekday in the native cycle.',admincfg_input('registration_start_week',$csConfig['registration_start_week'],'number',['min'=>0,'max'=>52,'required'=>true])); ?>
        <?php echo admincfg_field('registration_start_time','Registration opens at','',$csTimeControl('registration_start_time',$csConfig['registration_start_time'])); ?>
        <?php echo admincfg_field('registration_end_day','Registration closes on','',admincfg_select('registration_end_day',$csDays,$csConfig['registration_end_day'],false)); ?>
        <?php echo admincfg_field('registration_end_week','Registration closing week','0 = first matching weekday in the native cycle.',admincfg_input('registration_end_week',$csConfig['registration_end_week'],'number',['min'=>0,'max'=>52,'required'=>true])); ?>
        <?php echo admincfg_field('registration_end_time','Registration closes at','',$csTimeControl('registration_end_time',$csConfig['registration_end_time'])); ?>
        <?php echo admincfg_field('min_level','Minimum Guild Master level','Website request requirement. The game server retains its own requirements.',admincfg_input('min_level',$csConfig['min_level'],'number',['min'=>1,'max'=>1000000,'required'=>true])); ?>
        <?php echo admincfg_field('min_members','Minimum guild members','Website request requirement.',admincfg_input('min_members',$csConfig['min_members'],'number',['min'=>1,'max'=>1000,'required'=>true])); ?>
        <?php echo admincfg_field('claim_days','Reward claim period in days','Starts after the real winner has been verified.',admincfg_input('claim_days',$csConfig['claim_days'],'number',['min'=>1,'max'=>365,'required'=>true])); ?>
    </div></div></section>
    <section class="card admin-config-card"><div class="card-body"><h2>Optional native phase calendar</h2><p>Copy these times from your GameServer configuration. Unconfigured phases have no assumed dates. Week 0 is the first matching weekday of the native cycle. End times here are exclusive; phases may have gaps but cannot overlap registration, each other or battle.</p>
        <?php foreach(['signs'=>'Marks of Lord','qualification'=>'Qualified guild announcement','preparation'=>'Castle preparation'] as $phaseName=>$phaseTitle): $phase=$csConfig['phase_schedule'][$phaseName]??[];$phasePrefix='phase_schedule['.$phaseName.']'; ?>
        <fieldset class="siege-reward-group siege-phase"><legend><?php echo admincp_e($phaseTitle); ?></legend><div class="admin-config-grid">
            <?php echo admincfg_field($phasePrefix.'[enabled]','Show phase','',admincfg_select($phasePrefix.'[enabled]',['0'=>'Unconfigured','1'=>'Configured'],$phase?'1':'0',false)); ?>
            <?php foreach(['start'=>'Starts','end'=>'Ends'] as $boundary=>$boundaryTitle):
                echo admincfg_field($phasePrefix.'['.$boundary.'_day]',$boundaryTitle.' on','',admincfg_select($phasePrefix.'['.$boundary.'_day]',$csDays,$phase[$boundary.'_day']??3,false));
                echo admincfg_field($phasePrefix.'['.$boundary.'_week]',$boundaryTitle.' in cycle week','',admincfg_input($phasePrefix.'['.$boundary.'_week]',$phase[$boundary.'_week']??0,'number',['min'=>0,'max'=>52,'required'=>true]));
                echo admincfg_field($phasePrefix.'['.$boundary.'_time]',$boundaryTitle.' at','',$csTimeControl($phasePrefix.'['.$boundary.'_time]',$phase[$boundary.'_time']??'00:00'));
            endforeach; ?>
        </div></fieldset><?php endforeach; ?>
    </div></section>
    <section class="card admin-config-card"><div class="card-body"><h2>Distinct winner rewards</h2><p>Configure different rewards for members and the Guild Master. Each eligible account receives one role reward per verified event. VIP and currency delivery reuse the existing website systems; a name change cannot create another claim. Add the rewards you need, or select “No reward” to leave a role empty.</p><p>These are custom website prizes for the primary winning guild only. Allied guilds are excluded. Eligibility uses a complete membership snapshot within three minutes before battle, without checking attendance. Guild Master takes priority when an account has multiple characters. Missing roster evidence blocks prizes while an observed winner can still enter history.</p>
        <?php foreach (['member_rewards'=>'Guild members','master_rewards'=>'Guild Master'] as $roleKey=>$roleTitle): ?><fieldset class="siege-reward-group" data-siege-reward-group="<?php echo admincp_e($roleKey); ?>" data-siege-role-label="<?php echo admincp_e($roleTitle); ?>"><legend><?php echo admincp_e($roleTitle); ?></legend><div data-siege-reward-list>
            <?php foreach ($csRoleRows[$roleKey] as $rewardIndex=>$reward) $csRenderReward($roleKey,(string)$rewardIndex,$reward); ?>
        </div><button type="button" class="btn btn-outline-primary" data-siege-add-reward>Add reward</button><p class="siege-reward-feedback" data-siege-reward-feedback aria-live="polite"></p><template data-siege-reward-template><?php $csRenderReward($roleKey,'__INDEX__',[]); ?></template></fieldset><?php endforeach; ?>
    </div></section>
    <section class="card admin-config-card"><div class="card-body"><h2>Rules, benefits and messages</h2><div class="admin-config-grid">
        <?php foreach (['rules'=>['Participation rules',8000],'benefits'=>['Castle owner benefits',4000],'message'=>['Public and guild-panel message',2000]] as $copyKey=>$copyInfo) echo admincfg_field($copyKey,$copyInfo[0],'Text shown to players.','<textarea class="form-control" id="'.admincp_e($copyKey).'" name="'.admincp_e($copyKey).'" maxlength="'.$copyInfo[1].'" rows="5">'.admincp_e($csConfig[$copyKey]).'</textarea>'); ?>
    </div><button class="btn btn-primary mt-3" type="submit">Save Castle Siege settings</button></div></section>
</form>
<section class="card admin-config-card"><div class="card-body"><h2>Native guild participants</h2><p>Authoritative participants and registrations read from the game server. Website applications appear separately below.</p><div class="table-responsive"><table class="table"><thead><tr><th>Guild</th><th>Guild Master</th><th>Side</th><th>Members</th></tr></thead><tbody><?php foreach ($csAdminView['participants'] ?? [] as $participant): ?><tr><td><?php echo admincp_e($participant['guild_name'] ?? ''); ?></td><td><?php echo admincp_e($participant['master_name'] ?? ''); ?></td><td><?php echo ($participant['side'] ?? 0)===1?'Defender':'Attacker'; ?></td><td><?php echo (int)($participant['member_count'] ?? $participant['members'] ?? 0); ?></td></tr><?php endforeach; ?></tbody></table></div>
    <h3>Native in-game registrations</h3><div class="table-responsive"><table class="table"><thead><tr><th>Guild</th><th>Guild Master</th><th>Members</th></tr></thead><tbody><?php foreach ($csAdminView['native_registrations'] ?? [] as $nativeRegistration): ?><tr><td><?php echo admincp_e($nativeRegistration['guild_name'] ?? ''); ?></td><td><?php echo admincp_e($nativeRegistration['master_name'] ?? ''); ?></td><td><?php echo (int)($nativeRegistration['member_count'] ?? 0); ?></td></tr><?php endforeach; ?></tbody></table></div>
</div></section>
<section class="card admin-config-card"><div class="card-body"><h2>Website registration requests</h2><p>Approve or reject website applications. Approval does not insert or modify the emulator’s registration: the guild must register inside the game.</p><div class="table-responsive"><table class="table"><thead><tr><th>Guild / requester</th><th>Created</th><th>Status</th><th>Review</th></tr></thead><tbody><?php foreach ($csAdminView['registrations'] ?? [] as $request): ?><tr><td><?php echo admincp_e($request['guild_name'] ?? ''); ?><br><small><?php echo admincp_e($request['character'] ?? ''); ?></small></td><td><?php echo admincp_e($csAdminDate($request['created_at'] ?? null)); ?></td><td><?php echo admincp_e($csAdminStatus((string)($request['status'] ?? 'pending'))); ?></td><td><?php if (($request['status'] ?? '')==='pending'): ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="siege_action" value="review"><input type="hidden" name="registration_id" value="<?php echo (int)$request['id']; ?>"><label>Decision<?php echo $csReviewSelect((int)$request['id']); ?></label><label>Review note<textarea class="form-control" name="note" maxlength="1000" rows="2"></textarea></label><button class="btn btn-sm btn-outline-primary" type="submit">Save decision</button></form><?php else: echo admincp_e($request['admin_note'] ?? ''); endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php $csRenderPages('registration_pagination','Website registration pages'); ?></div></section>
<section class="card admin-config-card"><div class="card-body"><h2>Results and winner history</h2><p>Only a verified real result can create rewards. Earlier results without observed evidence remain unverified.</p><div class="table-responsive"><table class="table"><thead><tr><th>Cycle</th><th>Winner</th><th>Guild Master</th><th>Status</th><th>Verified at</th></tr></thead><tbody><?php foreach ($csAdminView['history'] ?? [] as $history): ?><tr><td><?php echo admincp_e($history['event_label'] ?? ''); ?></td><td><?php echo admincp_e($history['guild_name'] ?? '—'); ?></td><td><?php echo admincp_e($history['master_name'] ?? '—'); ?></td><td><?php echo admincp_e($csAdminStatus((string)($history['state'] ?? 'unverified'))); ?><?php if(!empty($history['result_review_required'])): ?><br><small>Prizes blocked: result changed</small><?php elseif(($history['reward_roster_verified']??null)===false): ?><br><small>No verified reward roster</small><?php endif; ?><?php if(($history['result_type']??'')==='uncontested'): ?><br><small>Uncontested defense</small><?php endif; ?></td><td><?php echo admincp_e($csAdminDate($history['verified_at'] ?? null)); ?></td></tr><?php endforeach; ?></tbody></table></div><?php $csRenderPages('history_pagination','Winner history pages'); ?></div></section>
<section class="card admin-config-card"><div class="card-body"><h2>Administration history</h2><div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach ($csAdminView['audit'] ?? [] as $event): ?><tr><td><?php echo admincp_e($csAdminDate($event['created_at'] ?? null)); ?></td><td><?php echo admincp_e($event['actor'] ?? ''); ?></td><td><?php echo admincp_e($event['event'] ?? $event['action'] ?? ''); ?></td><td><?php echo admincp_e(is_array($event['details'] ?? null) ? json_encode($event['details'],JSON_UNESCAPED_SLASHES) : ($event['details'] ?? '')); ?></td></tr><?php endforeach; ?></tbody></table></div><?php $csRenderPages('audit_pagination','Administration history pages'); ?></div></section>

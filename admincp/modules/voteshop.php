<?php
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(defined('__PATH_ADMINCP_MODULES__')&&empty($GLOBALS['admin_module_workspace_rendering'])){adminmodules_render('voteshop');return;}
echo '<h1 class="page-header">Community Rewards</h1>';
require_once dirname(__DIR__).'/inc/module-config.php';
/**
 * WebEngine AdminCP - Community Rewards manager
 * - Configure voting sites, point rewards and redemption costs
 * - View latest votes and redemptions
 */

# ---------------- save configuration ----------------
function voteshopSaveChanges() {
	admincp_require_post();
	$cfg = loadConfig('voteshop');
	if(!is_array($cfg)) $cfg = array();

	$cfg['active'] = admincfg_bool($_POST['setting_active']??'0','Community Rewards status');
	$cfg['shop_title'] = admincfg_text($_POST['setting_title']??null,'Exchange title',120);
	$cfg['points_name'] = admincfg_text($_POST['setting_points_name']??null,'Points name',80);
	$currencies = new \WebEngine\Backend\Commerce\CreditCurrencies(null, null, 'Me_MuOnline');
	$walletChoices = ['' => 'Legacy Community Rewards balance'] + $currencies->choices(true);
	$cfg['points_credit_config'] = admincfg_choice($_POST['setting_points_credit_config']??'','Community reward currency',array_keys($walletChoices));
	$cfg['coins_max_multiplier'] = admincfg_integer($_POST['setting_coins_mult']??20,'Maximum coin multiplier',1,100);
	$cfg['default_cooldown_hours'] = admincfg_integer($_POST['setting_default_cooldown']??24,'Default cooldown hours',1,8760);

	// selectable VIP durations
	$cfg['vip_durations']=admincp_config_durations($_POST['setting_vip_durations']??'',$cfg['vip_durations']??[7,15,30,60,90,365]);

	// vote sites (up to 12)
	$cfg['vote_sites'] = array();
	for($i = 0; $i < 12; $i++) {
		$title = admincfg_text($_POST['setting_site'.$i.'_title']??'','Vote site title',120,false);
		if($title===''){$cfg['vote_sites'][$i]=['active'=>false,'title'=>'','url'=>'','points'=>1,'cooldown_hours'=>24];continue;}
		$cfg['vote_sites'][$i] = array(
			'active' => admincfg_bool($_POST['setting_site'.$i.'_active']??'0','Vote site status'),
			'title' => $title,
			'url' => admincfg_url($_POST['setting_site'.$i.'_url']??'','Vote site URL',true),
			'points' => admincfg_integer($_POST['setting_site'.$i.'_points']??1,'Vote site points',1,2100000000),
			'cooldown_hours' => admincfg_integer($_POST['setting_site'.$i.'_cooldown']??24,'Vote site cooldown',1,8760),
		);
	}
	// keep at least 3 empty rows in the UI afterwards
	while(count($cfg['vote_sites']) < 3) {
		$cfg['vote_sites'][] = array('active' => false, 'title' => '', 'url' => '', 'points' => 1, 'cooldown_hours' => 24);
	}

	// VIP rewards (fixed 3 tiers)
	$tierNames = array('bronze', 'silver', 'gold');
	for($i = 1; $i <= 3; $i++) {
		if(!isset($cfg['vip_rewards'][$i-1])) $cfg['vip_rewards'][$i-1] = array('code' => 'vip_'.$tierNames[$i-1], 'level' => $i);
		$cfg['vip_rewards'][$i-1]['active'] = admincfg_bool($_POST['setting_vip'.$i.'_active']??'0','VIP reward status');
		$cfg['vip_rewards'][$i-1]['name'] = admincfg_text($_POST['setting_vip'.$i.'_name']??null,'VIP reward name',50);
		$cfg['vip_rewards'][$i-1]['base_days'] = admincfg_integer($_POST['setting_vip'.$i.'_days']??null,'VIP reward base days',1,36500);
		$cfg['vip_rewards'][$i-1]['base_cost'] = admincfg_integer($_POST['setting_vip'.$i.'_cost']??null,'VIP reward point cost',1,2100000000);
	}

	// Reward packs select the same central catalog as the paid store.
	$rows = admincfg_integer($_POST['setting_coin_rows']??12,'Currency reward rows',1,64);
	$cfg['coin_rewards'] = []; $codes = [];
	foreach($cfg['vip_rewards'] as $vip) $codes[(string)$vip['code']] = true;
	for($idx = 0; $idx < $rows; $idx++) {
		if(($_POST['setting_coin'.$idx.'_remove']??null)==='1')continue;
		$name = admincfg_text($_POST['setting_coin'.$idx.'_name']??'','Currency reward name',50,false);
		$reference = admincfg_text($_POST['setting_coin'.$idx.'_currency']??'','Reward currency',32,false);
		if($name===''&&$reference==='')continue;
		if($name==='')throw new DomainException('Enter a name for each currency reward.');
		$reference = admincfg_choice($reference,'Reward currency',array_keys($currencies->choices(true)));
		$code = admincfg_text($_POST['setting_coin'.$idx.'_code']??'','Reward code',50,false);
		if($code==='')$code='reward_'.substr($reference,7).'_'.bin2hex(random_bytes(4));
		if(!preg_match('/\A[A-Za-z0-9_-]{1,50}\z/D',$code)||isset($codes[$code]))throw new DomainException('Currency reward codes must be unique.');
		$codes[$code]=true;
		$maximum = intdiv(2100000000, $cfg['coins_max_multiplier']);
		$cfg['coin_rewards'][] = [
			'active' => admincfg_bool($_POST['setting_coin'.$idx.'_active']??'0','Currency reward status'),
			'code' => $code, 'credit_type' => $reference, 'name' => $name,
			'amount' => admincfg_integer($_POST['setting_coin'.$idx.'_amount']??null,'Currency reward amount',1,$maximum),
			'cost' => admincfg_integer($_POST['setting_coin'.$idx.'_cost']??null,'Currency reward cost',1,$maximum),
			'order' => $idx + 1,
		];
	}

	backend()->config()->save('voteshop', $cfg);
	message('success', 'Community Rewards settings saved.');
}

if(isset($_POST['submit_changes'])) {
	try{voteshopSaveChanges();}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}

$cfg = loadConfig('voteshop');
if(!is_array($cfg)) {
	message('error', 'voteshop.json could not be loaded (includes/config/voteshop.json).');
	return;
}
$currencyChoices = []; $currencies = null;
try {
	$currencies = new \WebEngine\Backend\Commerce\CreditCurrencies(null, null, 'Me_MuOnline');
	$currencyChoices = $currencies->choices(true);
} catch(Throwable $error) { message('error',admincp_e($error->getMessage())); }

function voteshopCheckbox($name, $checked) {
	return '<label class="mu-admin-inline-style-043" ><input type="radio" name="'.$name.'" value="1" '.($checked ? 'checked' : '').'/> Active</label> '
		. '<label class="mu-admin-inline-style-043" ><input type="radio" name="'.$name.'" value="0" '.($checked ? '' : 'checked').'/> Inactive</label>';
}
?>
<form action="" method="post">
<?php echo csrf_field(); ?>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>Module Status<br/><span>Enable or disable the Community Rewards.</span></th>
		<td><?php enabledisableCheckboxes('setting_active', $cfg['active'] ?? true, 'Enabled', 'Disabled'); ?></td>
	</tr>
	<tr>
		<th>Module Title<br/><span>Title shown to users.</span></th>
		<td><input  class="input-xxlarge mu-admin-inline-style-001" type="text" name="setting_title" value="<?php echo htmlspecialchars($cfg['shop_title'] ?? 'Community Rewards'); ?>"/></td>
	</tr>
	<tr>
		<th>Community Currency<br/><span>Voting, sharing, Discord linking and redemptions use this account wallet.</span></th>
		<td><?php echo admincfg_select('setting_points_credit_config',[''=>'Legacy Community Rewards balance']+$currencyChoices,$cfg['points_credit_config']??'',true); ?><br/><a href="<?php echo admincp_base(); ?>?module=creditsconfigs">Manage Credits Configurations</a><br/><span>Changing this selection uses the selected wallet's existing balance. Previous balances and reward cooldowns stay in their original storage.</span></td>
	</tr>
	<tr>
		<th>Legacy Points Name<br/><span>Display name when the legacy Community Rewards balance is selected. Central currencies use their Credits Configuration title.</span></th>
		<td><input class="mu-admin-inline-style-053"  type="text" name="setting_points_name" value="<?php echo htmlspecialchars($cfg['points_name'] ?? 'Vote Points'); ?>"/></td>
	</tr>
	<tr>
		<th>Coin Multiplier Max<br/><span>Maximum amount multiplier players can select on coin rewards (example: 100 = up to x100).</span></th>
		<td><input class="mu-admin-inline-style-039"  type="text" name="setting_coins_mult" value="<?php echo htmlspecialchars((string)($cfg['coins_max_multiplier'] ?? 20)); ?>"/></td>
	</tr>
	<tr>
		<th>Default Cooldown (hours)<br/><span>Fallback cooldown used by vote sites that don't define their own.</span></th>
		<td><input class="mu-admin-inline-style-039"  type="text" name="setting_default_cooldown" value="<?php echo htmlspecialchars((string)($cfg['default_cooldown_hours'] ?? 24)); ?>"/></td>
	</tr>
	<tr>
		<th>VIP Durations (days)<br/><span>Selectable VIP durations, comma separated (example: 7,15,30,60,90,365).</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_vip_durations" value="<?php echo htmlspecialchars(implode(',', is_array($cfg['vip_durations'] ?? null) ? $cfg['vip_durations'] : array(7,15,30,60,90,365))); ?>"/></td>
	</tr>
</table>

<h3>Voting Sites</h3>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr><th class="mu-admin-inline-style-052" >Active</th><th>Site Title</th><th>Vote Link</th><th class="mu-admin-inline-style-050" >Points</th><th class="mu-admin-inline-style-051" >Cooldown (h)</th></tr>
	<?php
	$sites = is_array($cfg['vote_sites'] ?? null) ? $cfg['vote_sites'] : array();
	// show 12 rows (existing + empty for new sites)
	for($i = 0; $i < 12; $i++) {
		$s = is_array($sites[$i] ?? null) ? $sites[$i] : array();
		$title = $s['title'] ?? '';
		$url = $s['url'] ?? '';
		$points = $s['points'] ?? 1;
		$cooldown = $s['cooldown_hours'] ?? ((int)($cfg['default_cooldown_hours'] ?? 24));
		$active = $s['active'] ?? false;
		echo '<tr>';
			echo '<td>'.voteshopCheckbox('setting_site'.$i.'_active', $active).'</td>';
			echo '<td><input class="mu-admin-inline-style-001" type="text"  name="setting_site'.$i.'_title" value="'.htmlspecialchars((string)$title).'" placeholder="e.g. XtremeTop100"/></td>';
			echo '<td><input class="mu-admin-inline-style-001" type="text"  name="setting_site'.$i.'_url" value="'.htmlspecialchars((string)$url).'" placeholder="https://..."/></td>';
			echo '<td><input class="mu-admin-inline-style-046" type="text"  name="setting_site'.$i.'_points" value="'.htmlspecialchars((string)$points).'"/></td>';
			echo '<td><input class="mu-admin-inline-style-039" type="text"  name="setting_site'.$i.'_cooldown" value="'.htmlspecialchars((string)$cooldown).'"/></td>';
		echo '</tr>';
	}
	?>
</table>

<h3>VIP Rewards (base days = the cost you set applies to this duration)</h3>
<p>VIP descriptions and perks are shared with the store by VIP tier. <a href="<?php echo admincp_base(); ?>?module=vipshop">Edit VIP package perks in VIP Store</a>.</p>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr><th class="mu-admin-inline-style-002" >Rank</th><th>Active</th><th>Name</th><th>Base Days</th><th>Base Cost (points)</th></tr>
	<?php
	$vipDefaults = array('VIP Bronze', 'VIP Silver', 'VIP Gold');
	for($i = 1; $i <= 3; $i++) {
		$v = is_array($cfg['vip_rewards'][$i-1] ?? null) ? $cfg['vip_rewards'][$i-1] : array();
		$name = $v['name'] ?? $vipDefaults[$i-1];
		$days = $v['base_days'] ?? 30;
		$cost = $v['base_cost'] ?? (60 * $i);
		$active = $v['active'] ?? true;
		echo '<tr>';
			echo '<th>'.$vipDefaults[$i-1].' (Level '.$i.')</th>';
			echo '<td>'.voteshopCheckbox('setting_vip'.$i.'_active', $active).'</td>';
			echo '<td><input class="mu-admin-inline-style-001" type="text"  name="setting_vip'.$i.'_name" value="'.htmlspecialchars((string)$name).'"/></td>';
			echo '<td><input class="mu-admin-inline-style-050" type="text"  name="setting_vip'.$i.'_days" value="'.htmlspecialchars((string)$days).'"/></td>';
			echo '<td><input class="mu-admin-inline-style-039" type="text"  name="setting_vip'.$i.'_cost" value="'.htmlspecialchars((string)$cost).'"/></td>';
		echo '</tr>';
	}
	?>
</table>

<h3>Currency Rewards</h3>
<p>Choose any account currency from Credits Configurations. Use an empty row to add a pack, or select Remove to delete one.</p>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr><th>Currency</th><th>Active</th><th>Display Name</th><th>Amount</th><th>Cost (community currency)</th><th>Remove</th></tr>
	<?php
	$coinRows = array_values(is_array($cfg['coin_rewards']??null)?$cfg['coin_rewards']:[]);
	$rowCount = min(64,max(12,count($coinRows)+3));
	echo '<input type="hidden" name="setting_coin_rows" value="'.$rowCount.'"/>';
	for($idx=0;$idx<$rowCount;$idx++) {
		$c = is_array($coinRows[$idx]??null)?$coinRows[$idx]:[];
		$reference=(string)($c['credit_type']??'');
		if($currencies!==null&&$reference!==''&&strpos($reference,'credit:')!==0){
			try{$reference=$currencies->legacyReference($reference,loadConfig('vipshop'));}catch(Throwable $error){}
		}
		$choices=[''=>'Select a currency']+$currencyChoices;
		if($reference!==''&&!isset($choices[$reference]))$choices[$reference]='Unavailable: '.$reference;
		echo '<tr>';
			echo '<td>'.admincfg_select('setting_coin'.$idx.'_currency',$choices,$reference,true).'<input type="hidden" name="setting_coin'.$idx.'_code" value="'.admincp_e($c['code']??'').'"/></td>';
			echo '<td>'.voteshopCheckbox('setting_coin'.$idx.'_active', $c['active']??false).'</td>';
			echo '<td><input class="mu-admin-inline-style-001" maxlength="50" type="text" name="setting_coin'.$idx.'_name" value="'.admincp_e($c['name']??'').'"/></td>';
			echo '<td><input class="mu-admin-inline-style-044" type="number" min="1" name="setting_coin'.$idx.'_amount" value="'.admincp_e($c['amount']??100).'"/></td>';
			echo '<td><input class="mu-admin-inline-style-044" type="number" min="1" name="setting_coin'.$idx.'_cost" value="'.admincp_e($c['cost']??10).'"/></td>';
			echo '<td><input type="checkbox" name="setting_coin'.$idx.'_remove" value="1" aria-label="Remove currency reward"/></td>';
		echo '</tr>';
	}
	?>
</table>

<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
	</tr>
</table>
</form>

<h3>Latest votes</h3>
<?php
try {
	$shop = new VoteShop();
	$votes = $shop->getAllVotes(200);
	if(!is_array($votes) || count($votes) == 0) {
		message('info', 'There are no votes yet.');
	} else {
		echo '<table class="table table-striped table-bordered table-hover" id="zero_config">';
			echo '<thead><tr>';
				echo '<th>#</th>';
				echo '<th>User</th>';
				echo '<th>Site</th>';
				echo '<th>Points</th>';
				echo '<th>IP</th>';
				echo '<th>Date</th>';
			echo '</tr></thead><tbody>';
		$siteMap = array();
		foreach($shop->voteSites(false) as $st) $siteMap[(int)$st['id']] = $st['title'];
		foreach($votes as $vRow) {
			echo '<tr>';
				echo '<td>'.(int)$vRow['id'].'</td>';
				echo '<td>'.htmlspecialchars((string)$vRow['username']).' (#'.(int)$vRow['user_id'].')</td>';
				echo '<td>'.htmlspecialchars($siteMap[(int)$vRow['vote_site']] ?? ('Site #'.(int)$vRow['vote_site'])).'</td>';
				echo '<td class="mu-admin-inline-style-049" >+'.(int)$vRow['points'].' '.admincp_e($vRow['credit_name']??'Points').'</td>';
				echo '<td>'.htmlspecialchars((string)($vRow['ip'] ?? '-')).'</td>';
				echo '<td>'.date('m/d/Y H:i', strtotime($vRow['created_at'])).'</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
?>

<h3>Latest redemptions</h3>
<?php
try {
	$shop = new VoteShop();
	$redemptions = $shop->getAllRedemptions(200);
	if(!is_array($redemptions) || count($redemptions) == 0) {
		message('info', 'There are no redemptions yet.');
	} else {
		echo '<table class="table table-striped table-bordered table-hover" id="zero_config2">';
			echo '<thead><tr>';
				echo '<th>#</th>';
				echo '<th>User</th>';
				echo '<th>Reward</th>';
				echo '<th>Details</th>';
				echo '<th>Points Spent</th>';
				echo '<th>Date</th>';
			echo '</tr></thead><tbody>';
		foreach($redemptions as $rRow) {
			$details = '';
			if($rRow['reward_type'] == 'vip') {
				$details = 'VIP level '.(int)$rRow['vip_level'].', '.(int)$rRow['vip_days'].' days';
			} else {
				$details = number_format((int)$rRow['credits_amount']).' '.admincp_e($shop->currencyName((string)$rRow['credits_type']));
			}
			echo '<tr>';
				echo '<td>'.(int)$rRow['id'].'</td>';
				echo '<td>'.htmlspecialchars((string)$rRow['username']).' (#'.(int)$rRow['user_id'].')</td>';
				echo '<td>'.htmlspecialchars((string)$rRow['reward_name']).'</td>';
				echo '<td>'.$details.'</td>';
				echo '<td class="mu-admin-inline-style-049" >-'.(int)$rRow['points_spent'].' '.admincp_e($rRow['credit_name']??'Points').'</td>';
				echo '<td>'.date('m/d/Y H:i', strtotime($rRow['created_at'])).'</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
?>

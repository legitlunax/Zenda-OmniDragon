<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 *
 * VoteShop
 * Community Rewards module: players click vote-site links (credit awarded on click,
 * no vote verification), earn points and redeem them for VIP or coins for free.
 *
 * @version 1.0.0
 * @author WebEngine
 */

require_once dirname(__DIR__).'/backend/autoload.php';

class VoteShop {

	private $_config = array();
	private $_dbWeb;
	private $_vipShop = null;
	private $_currencies;

	function __construct($database = null, ?array $configuration = null, ?VIPShop $store = null) {
		// web tables (voting data) live in the WEBENGINE schema
		try {
			$this->_dbWeb = $database ?? Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
		} catch (Throwable $e) {
			$this->_dbWeb = $database ?? Connection::Database('Me_MuOnline');
		}
		$cfg = $configuration ?? loadConfig('voteshop');
		if(!is_array($cfg)) throw new Exception('VoteShop configuration could not be loaded (includes/config/voteshop.json).');
		$this->_config = $cfg;
		$this->_currencies = new \WebEngine\Backend\Commerce\CreditCurrencies($this->_dbWeb, null, 'Me_MuOnline');
		$this->_vipShop = $store;
	}

	# ============================================================
	# CONFIG HELPERS
	# ============================================================

	public function isActive() {
		return (bool)($this->_config['active'] ?? false);
	}

	public function shopTitle() {
		return $this->_config['shop_title'] ?? 'Community Rewards';
	}

	public function pointsName() {
		if($this->_currencies !== null && $this->pointsReference() !== '') {
			$config = $this->_currencies->resolve($this->pointsReference());
			return (string)$config['config_title'];
		}
		return $this->_config['points_name'] ?? 'Vote Points';
	}

	/** The selected Credits Configuration is shared by all community earning sources. */
	public function pointsReference() {
		$reference = trim((string)($this->_config['points_credit_config'] ?? ''));
		if($this->_currencies !== null && $reference !== '') {
			$config = $this->_currencies->resolve($reference);
			if(($config['config_user_col_id'] ?? '') === 'character') throw new Exception('Community rewards require an account currency.');
		}
		return $reference;
	}

	public function currencyName($reference) {
		if(!is_string($reference) || strpos($reference, 'credit:') !== 0) return (string)$reference;
		try { return (string)$this->_currencies->resolve($reference)['config_title']; }
		catch(Throwable $error) { return $reference; }
	}

	public function coinMaxMultiplier() {
		return \WebEngine\Backend\Commerce\ShopOptions::coinMaxMultiplier($this->_config);
	}

	public function vipDurations() {
		return \WebEngine\Backend\Commerce\ShopOptions::vipDurations($this->_config);
	}

	public function defaultCooldownHours() {
		$h = (int)($this->_config['default_cooldown_hours'] ?? 24);
		return ($h > 0) ? $h : 24;
	}

	/**
	 * all configured vote sites (with their array-index id)
	 */
	public function voteSites($activeOnly = false) {
		$list = array();
		$raw = is_array($this->_config['vote_sites'] ?? null) ? $this->_config['vote_sites'] : array();
		foreach($raw as $id => $site) {
			if(!is_array($site)) continue;
			if($activeOnly && !($site['active'] ?? false)) continue;
			$list[] = array(
				'id' => $id,
				'title' => (string)($site['title'] ?? 'Vote Site'),
				'url' => (string)($site['url'] ?? ''),
				'points' => max(1, (int)($site['points'] ?? 1)),
				'cooldown_hours' => ((int)($site['cooldown_hours'] ?? 0) > 0) ? (int)$site['cooldown_hours'] : $this->defaultCooldownHours(),
				'active' => (bool)($site['active'] ?? false),
			);
		}
		return $list;
	}

	/**
	 * one vote site by its array-index id
	 */
	public function findVoteSite($id) {
		if(!Validator::UnsignedNumber($id)) return null;
		foreach($this->voteSites(false) as $site) {
			if((int)$site['id'] === (int)$id) return $site;
		}
		return null;
	}

	# ============================================================
	# POINTS LEDGER
	# ============================================================

	/**
	 * current points balance of a user (0 when no row)
	 */
	public function userPoints($userid, $username = null) {
		if(!$userid) return 0;
		if($this->pointsReference() !== '') {
			if(!is_string($username) || $username === '') {
				$username = $this->_currencies->usernameForId((int)$userid);
			}
			return $this->_currencies->balance($this->pointsReference(), $username);
		}
		$row = $this->_dbWeb->fetchOneOrFail("SELECT TOP 1 points FROM ".ZendaWeb_VOTESHOP_POINTS." WHERE user_id = ?", array((int)$userid));
		return is_array($row) ? max(0, (int)($row['points'] ?? 0)) : 0;
	}

	/**
	 * Credit/debit the selected wallet atomically; an insufficient debit fails.
	 * returns the new balance
	 */
	public function adjustPoints($userid, $username, $amount) {
		if(!Validator::UnsignedNumber($userid)) throw new Exception('Invalid account.');
		if(filter_var($amount, FILTER_VALIDATE_INT) === false) throw new Exception('Invalid points amount.');
		$operation = function() use($userid, $username, $amount) {
			$this->_lockAccount((int)$userid, $username);
			$balance = $this->_adjustWallet((int)$userid, $username, (int)$amount, 'community_adjustment');
			if($this->_currencies !== null) $this->_currencies->assertTransactionActive();
			return $balance;
		};
		return $this->_dbWeb->db->inTransaction() ? $operation() : $this->_dbWeb->transaction($operation);
	}

	private function _lockAccount($userid, $username) {
		if($this->_currencies === null) return;
		$account = $this->_currencies->lockAccount($username);
		if((int)$account['user_id'] !== (int)$userid) throw new Exception('Invalid account.');
	}

	private function _adjustWallet($userid, $username, $amount, $source) {
		if($amount < -2100000000 || $amount > 2100000000) throw new Exception('Invalid points amount.');
		$reference = $this->pointsReference();
		if($reference !== '') return $this->_currencies->adjust($reference, $username, $amount, $source);
		$balance = $this->_ensurePointsRow($userid, $username);
		$next = (int)$balance['points'] + $amount;
		if($next < 0) throw new Exception('You do not have enough '.$this->pointsName().' for this reward.');
		if($next > 2100000000) throw new Exception('The points balance cannot receive this reward.');
		if($amount !== 0) $this->_dbWeb->executeOrFail("UPDATE ".ZendaWeb_VOTESHOP_POINTS." SET points = points + ?, updated_at = GETDATE() WHERE user_id = ?", [$amount, $userid]);
		return $next;
	}

	/**
	 * guarantees the points row exists for a user (used before claiming)
	 */
	private function _ensurePointsRow($userid, $username) {
		if(!Validator::UnsignedNumber($userid)) throw new Exception('Invalid account.');
		if(!check_value($username)) throw new Exception('Invalid account.');
		$exists = $this->_dbWeb->fetchOneOrFail("SELECT TOP 1 user_id, points FROM ".ZendaWeb_VOTESHOP_POINTS." WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?", array((int)$userid));
		if(!is_array($exists)) {
			$this->_dbWeb->executeOrFail("INSERT INTO ".ZendaWeb_VOTESHOP_POINTS." (user_id, username, points) VALUES (?, ?, 0)", array((int)$userid, $username));
			$exists = ['user_id' => (int)$userid, 'points' => 0];
		}
		return $exists;
	}

	# ============================================================
	# VOTING (click = credit, no verification of the actual vote)
	# ============================================================

	/**
	 * info about the user's last click on a vote site:
	 *   null when never voted there, otherwise the row
	 */
	public function lastVote($userid, $siteId) {
		if(!Validator::UnsignedNumber($userid)) return null;
		$row = $this->_dbWeb->fetchOneOrFail("SELECT TOP 1 * FROM ".ZendaWeb_VOTESHOP_VOTE_LOG." WHERE user_id = :u AND vote_site = :s ORDER BY id DESC", array('u' => (int)$userid, 's' => (int)$siteId));
		return is_array($row) ? $row : null;
	}

	/**
	 * seconds until the user can click this vote site again (0 = can vote now)
	 * for the configured per-site cooldown
	 */
	public function voteCooldownLeft($userid, $siteId) {
		$site = $this->findVoteSite($siteId);
		if(!is_array($site)) return 0;
		$last = $this->lastVote($userid, $siteId);
		if(!is_array($last)) return 0;
		$next = strtotime((string)$last['created_at']) + ((int)$site['cooldown_hours'] * 3600);
		$left = $next - time();
		return ($left > 0) ? $left : 0;
	}

	/**
	 * registers a vote click: validates the site and the cooldown,
	 * credits the points and logs the click. returns points awarded.
	 */
	public function registerVote($userid, $username, $siteId, $ip = null) {
		if(!$this->isActive()) throw new Exception('The community rewards is currently unavailable.');
		if(!Validator::UnsignedNumber($userid)) throw new Exception('Invalid account.');
		if(!check_value($username)) throw new Exception('Invalid account.');
		if(!$this->_dbWeb) throw new Exception('Database unavailable, please try again.');

		$site = $this->findVoteSite($siteId);
		if(!is_array($site)) throw new Exception('The selected vote site does not exist.');
		if(!$site['active']) throw new Exception('This vote site is currently disabled.');
		if(!check_value($site['url']) || !preg_match('#^https?://#i', $site['url'])) throw new Exception('The vote site link is not configured.');

		$this->_dbWeb->transaction(function() use($userid, $username, $siteId, $site, $ip) {
			$this->_lockAccount((int)$userid, $username);
			// A stable account lock keeps cooldowns intact when the wallet changes.
			$this->_ensurePointsRow($userid, $username);
			$left = $this->voteCooldownLeft($userid, $siteId);
			if($left > 0) throw new Exception('You already clicked this vote site. You can click again in '.$this->_formatWait($left).'.');
			$this->_adjustWallet((int)$userid, $username, (int)$site['points'], 'community_vote');
			$this->_dbWeb->executeOrFail(
				"INSERT INTO ".ZendaWeb_VOTESHOP_VOTE_LOG." (user_id, username, vote_site, points, ip, credit_reference, credit_name) VALUES (?, ?, ?, ?, ?, ?, ?)",
				[(int)$userid, $username, (int)$siteId, (int)$site['points'], check_value($ip) ? substr((string)$ip, 0, 45) : null, $this->pointsReference() ?: null, $this->pointsName()]
			);
			$this->_currencies->assertTransactionActive();
		});

		$this->_log('vote', $username.' clicked '.$site['title'].' (+'.(int)$site['points'].' pts)');
		return (int)$site['points'];
	}

	/**
	 * latest vote clicks of a user
	 */
	public function getUserVotes($userid, $limit = 20) {
		if(!Validator::UnsignedNumber($userid)) return array();
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 20;
		$result = $this->_dbWeb->query_fetch("SELECT TOP ".$limit." * FROM ".ZendaWeb_VOTESHOP_VOTE_LOG." WHERE user_id = :u ORDER BY id DESC", array('u' => (int)$userid));
		return is_array($result) ? $result : array();
	}

	# ============================================================
	# REWARDS
	# ============================================================

	/**
	 * active VIP rewards
	 */
	public function vipRewards() {
		$list = array();
		$raw = is_array($this->_config['vip_rewards'] ?? null) ? $this->_config['vip_rewards'] : array();
		foreach($raw as $vip) {
			if(!is_array($vip)) continue;
			if(!($vip['active'] ?? false)) continue;
			$list[] = $vip;
		}
		usort($list, function($a, $b) { return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)); });
		return $list;
	}

	/**
	 * active coin rewards
	 */
	public function coinRewards() {
		$list = array();
		$raw = is_array($this->_config['coin_rewards'] ?? null) ? $this->_config['coin_rewards'] : array();
		foreach($raw as $coin) {
			if(!is_array($coin)) continue;
			if(!($coin['active'] ?? false)) continue;
			$reference = (string)($coin['credit_type'] ?? '');
			if(strpos($reference, 'credit:') !== 0) $reference = $this->_currencies->legacyReference($reference, loadConfig('vipshop'));
			$config = $this->_currencies->resolve($reference);
			if(($config['config_user_col_id'] ?? '') === 'character') throw new Exception('Community reward packs require an account currency.');
			$coin['credit_type'] = $reference;
			$coin['currency_name'] = (string)$config['config_title'];
			$coin['currency_title'] = (string)$config['config_title'];
			$list[] = $coin;
		}
		usort($list, function($a, $b) { return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)); });
		return $list;
	}

	/**
	 * find a reward by code (both categories); adds reward_type
	 */
	public function findReward($code) {
		if(!check_value($code)) return null;
		foreach($this->vipRewards() as $r) {
			if(($r['code'] ?? '') === $code) {
				$r['reward_type'] = 'vip';
				return $r;
			}
		}
		foreach($this->coinRewards() as $r) {
			if(($r['code'] ?? '') === $code) {
				$r['reward_type'] = 'coins';
				return $r;
			}
		}
		return null;
	}

	/**
	 * points cost of a VIP reward for a duration (base cost * days / base_days)
	 */
	public function vipRewardCost($code, $days) {
		$reward = $this->findReward($code);
		if(!is_array($reward) || $reward['reward_type'] !== 'vip') return null;
		$baseDays = max(1, (int)($reward['base_days'] ?? 30));
		return (int)ceil((int)($reward['base_cost'] ?? 0) * ((int)$days / $baseDays));
	}

	/**
	 * points cost of a coin reward for a multiplier (cost * multiplier)
	 */
	public function coinRewardCost($code, $multiplier) {
		$reward = $this->findReward($code);
		if(!is_array($reward) || $reward['reward_type'] !== 'coins') return null;
		return (int)($reward['cost'] ?? 0) * (int)$multiplier;
	}

	# ============================================================
	# REDEMPTION
	# ============================================================

	/**
	 * vipshop instance (shared delivery layer: VIP/coins to the game DB)
	 */
	private function _vipShopInstance() {
		if($this->_vipShop === null) $this->_vipShop = new VIPShop($this->_dbWeb, loadConfig('vipshop'), 'Me_MuOnline');
		return $this->_vipShop;
	}

	/**
	 * Redeem a reward; the debit, delivery and history commit together.
	 */
	public function redeem($userid, $username, $code, $vipDays = null, $multiplier = 1) {
		if(!$this->isActive()) throw new Exception('The community rewards is currently unavailable.');
		if(!Validator::UnsignedNumber($userid)) throw new Exception('Invalid account.');
		if(!check_value($username)) throw new Exception('Invalid account.');

		$reward = $this->findReward($code);
		if(!is_array($reward)) throw new Exception('The selected reward does not exist.');

		$shop = $this->_vipShopInstance();

		if($reward['reward_type'] === 'vip') {
			$days = (int)($vipDays !== null ? $vipDays : (int)($reward['base_days'] ?? 30));
			if(!in_array($days, $this->vipDurations(), true)) throw new Exception('The selected VIP duration is invalid.');
			$cost = $this->vipRewardCost($code, $days);
			// anti-downgrade: never replace a higher active VIP with a lower one
			if(!$shop->canBuyVipLevel($username, (int)$reward['level'])) throw new Exception('You already have a higher VIP active. You can only get this rank once it expires.');
			$vipLevel = (int)$reward['level'];
			$vipDaysFinal = $days;
			$creditsType = null;
			$creditsAmount = null;
		} else {
			$multiplier = (int)$multiplier;
			if($multiplier < 1) $multiplier = 1;
			if($multiplier > $this->coinMaxMultiplier()) $multiplier = $this->coinMaxMultiplier();
			$cost = $this->coinRewardCost($code, $multiplier);
			$vipLevel = null;
			$vipDaysFinal = null;
			$creditsType = $reward['credit_type'];
			$creditsAmount = (int)($reward['amount'] ?? 0) * $multiplier;
		}

		if((int)$cost < 1 || $cost > 2100000000) throw new Exception('Invalid reward cost.');
		if($creditsAmount !== null && ($creditsAmount < 1 || $creditsAmount > 2100000000)) throw new Exception('Invalid reward amount.');

		$this->_dbWeb->transaction(function() use($userid, $username, $reward, $shop, $cost, $vipLevel, $vipDaysFinal, $creditsType, $creditsAmount) {
			$this->_lockAccount((int)$userid, $username);
			$this->_ensurePointsRow($userid, $username);
			// Check the active tier under the same transaction as VIP delivery.
			if($reward['reward_type'] === 'vip' && !$shop->canBuyVipLevel($username, $vipLevel)) throw new Exception('You already have a higher VIP active. You can only get this rank once it expires.');
			$this->_adjustWallet((int)$userid, $username, -(int)$cost, 'community_redemption');
			if($reward['reward_type'] === 'vip') {
				$shop->deliverVip($username, $vipLevel, $vipDaysFinal);
			} else {
				$shop->deliverCoins($username, $creditsType, $creditsAmount, 'community-reward');
			}
			// The legacy reward_name column is NVARCHAR(50).
			preg_match('/\A.{0,50}/us', (string)$reward['name'], $name);
			$this->_dbWeb->executeOrFail(
				"INSERT INTO ".ZendaWeb_VOTESHOP_REDEMPTIONS." (user_id, username, reward_code, reward_type, reward_name, vip_level, vip_days, credits_type, credits_amount, points_spent, delivered, credit_reference, credit_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)",
				[(int)$userid, $username, $reward['code'], $reward['reward_type'], $name[0]??'', $vipLevel, $vipDaysFinal, $creditsType, $creditsAmount, (int)$cost, $this->pointsReference() ?: null, $this->pointsName()]
			);
			$this->_currencies->assertTransactionActive();
		});

		$this->_log('redeem', $username.' redeemed '.$reward['name'].' for '.(int)$cost.' pts');
		return true;
	}

	/**
	 * user's redemption history
	 */
	public function getUserRedemptions($userid, $limit = 20) {
		if(!Validator::UnsignedNumber($userid)) return array();
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 20;
		$result = $this->_dbWeb->query_fetch("SELECT TOP ".$limit." * FROM ".ZendaWeb_VOTESHOP_REDEMPTIONS." WHERE user_id = :u ORDER BY id DESC", array('u' => (int)$userid));
		return is_array($result) ? $result : array();
	}

	/**
	 * all redemptions (admin panel)
	 */
	public function getAllRedemptions($limit = 250) {
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 250;
		$result = $this->_dbWeb->query_fetch("SELECT TOP ".$limit." * FROM ".ZendaWeb_VOTESHOP_REDEMPTIONS." ORDER BY id DESC");
		return is_array($result) ? $result : array();
	}

	/**
	 * all vote clicks (admin panel)
	 */
	public function getAllVotes($limit = 250) {
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 250;
		$result = $this->_dbWeb->query_fetch("SELECT TOP ".$limit." * FROM ".ZendaWeb_VOTESHOP_VOTE_LOG." ORDER BY id DESC");
		return is_array($result) ? $result : array();
	}

	# ============================================================
	# PRIVATE
	# ============================================================

	private function _formatWait($seconds) {
		$seconds = (int)$seconds;
		if($seconds < 60) return $seconds.'s';
		if($seconds < 3600) return (int)ceil($seconds / 60).'m';
		$h = (int)floor($seconds / 3600);
		$m = (int)ceil(($seconds % 3600) / 60);
		return $h.'h'.($m > 0 ? ' '.$m.'m' : '');
	}

	private function _log($type, $message) {
		$line = '['.date('Y-m-d H:i:s').'] ['.strtoupper($type).'] '.$message."\n";
		@file_put_contents(__PATH_LOGS__.'voteshop.log', $line, FILE_APPEND);
	}
}

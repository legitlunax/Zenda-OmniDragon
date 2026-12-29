
<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * * @version 1.2.5
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2023 Lautaro Angelico, All Rights Reserved
 * * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */
if(!isLoggedIn()) redirect(1,'login');

try {
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
	$vote = new Vote();
	
	// Handle Vote Submission
	if(isset($_POST['submit'])) {
		try {
			if(!csrf_validate()) throw new Exception('Invalid security token, please reload the page.');
			$vote->setUserid($_SESSION['userid']);
			$vote->setIp($_SERVER['REMOTE_ADDR']);
			$vote->setVotesiteId($_POST['voting_site_id']);
			$vote->vote(); // Database logic & redirect handled in class.vote.php
		} catch (Exception $ex) {
			message('error', $ex->getMessage());
		}
	}
	
	// Calculate current votes for the UI display
	try {
		$db_we = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
	} catch (Throwable $e) {
		$db_we = Connection::Database('Me_MuOnline');
	}
	$time_limit = time() - 86400; // Last 24 hours
	
	$total_votes = 0;
	try {
		$userId = (int)($_SESSION['userid'] ?? 0);
		if($userId > 0) {
			$checkVotes = $db_we->query_fetch_single("SELECT COUNT(*) as total FROM ".ZendaWeb_VOTE_LOGS." WHERE user_id = ? AND timestamp >= ?", array($userId, $time_limit));
			$total_votes = is_array($checkVotes) ? (int)($checkVotes['total'] ?? 0) : 0;
		}
	} catch (\Throwable $e) {
		$total_votes = 0;
	}
	
	echo '<div class="muex-vote-wrapper">';
		
		// Header Section
		echo '<div class="muex-header">';
			echo '<div class="muex-title">Vote for MuEx</div>';
			echo '<div class="muex-subtitle">Support the server daily and earn exclusive VIP rewards!</div>';
		echo '</div>';
		
		// VIP Information Panel
		echo '<div class="muex-vip-panel">';
			echo '<div class="muex-vip-card vip-bronze">';
				echo '<div class="muex-vip-name txt-bronze">VIP Bronze</div>';
				echo '<div class="muex-vip-req">1 Vote = 12 Hours</div>';
			echo '</div>';
			echo '<div class="muex-vip-card vip-silver">';
				echo '<div class="muex-vip-name txt-silver">VIP Silver</div>';
				echo '<div class="muex-vip-req">3 Votes = 24 Hours</div>';
			echo '</div>';
			echo '<div class="muex-vip-card vip-gold">';
				echo '<div class="muex-vip-name txt-gold">VIP Gold</div>';
				echo '<div class="muex-vip-req">5 Votes = 48 Hours</div>';
			echo '</div>';
		echo '</div>';
		
		// Player Progress
		echo '<div class="muex-progress">';
			echo 'You have voted <strong>'.$total_votes.'</strong> times in the last 24 hours.';
		echo '</div>';
		
		// Voting Table
		echo '<table class="muex-table">';
			echo '<tr>';
				echo '<th>Gaming Top Sites</th>';
				echo '<th class="mu-usercp-vote-style-001" >Action</th>';
			echo '</tr>';

			$vote_sites = $vote->retrieveVotesites();
			if(is_array($vote_sites)) {
				foreach($vote_sites as $thisVotesite) {
					echo '<tr>';
						echo '<td><strong>'.htmlspecialchars((string)$thisVotesite['votesite_title'], ENT_QUOTES, 'UTF-8').'</strong></td>';
						echo '<td class="mu-usercp-vote-style-001">';
							echo '<form action="" method="post" target="_blank" onsubmit="setTimeout(function() { window.location.reload(); }, 1500);">';
								echo csrf_field();
								echo '<input type="hidden" name="voting_site_id" value="'.(int)$thisVotesite['votesite_id'].'"/>';
								echo '<button name="submit" value="submit" class="muex-btn">Vote Now</button>';
							echo '</form>';
						echo '</td>';
					echo '</tr>';
				}
			}
		echo '</table>';
		
	echo '</div>';
	
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
?>
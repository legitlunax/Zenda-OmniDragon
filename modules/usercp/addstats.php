<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.1
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

if(!isLoggedIn()) redirect(1,'login');

echo '<div class="page-title">'.lang('module_titles_txt_25').'</div>';

try {
	
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	if(!isset($custom['character_cmd']) || !is_array($custom['character_cmd'])) {
		$custom['character_cmd'] = [];
	}
	$maxStats = mconfig('addstats_max_stats');
	
	$Character = new Character();
	// The character columns are owned by the character service and resolved
	// from the authority in force: an activated draft owns them and refuses
	// one it did not review, and a legacy installation keeps its profile
	// identifiers.
	$columns = $Character->characterColumns(['class','name','points','str','agi','vit','ene','cmd']);
	$classCol = $columns['class'];
	$nameCol = $columns['name'];
	$pointsCol = $columns['points'];
	$strCol = $columns['str'];
	$agiCol = $columns['agi'];
	$vitCol = $columns['vit'];
	$eneCol = $columns['ene'];
	$AccountCharacters = $Character->AccountCharacter($_SESSION['username']);
	if(!is_array($AccountCharacters)) throw new Exception(lang('error_46',true));
	
	if(check_value($_POST['submit'] ?? null)) {
		try {
			if(function_exists('csrf_validate') && !csrf_validate()) throw new DomainException('Invalid security token. Reload the page and try again.');
			$Character->setUserid($_SESSION['userid']);
			$Character->setUsername($_SESSION['username']);
			$Character->setCharacter($_POST['character'] ?? null);
			if(check_value($_POST['add_str'] ?? null)) $Character->setStrength($_POST['add_str']);
			if(check_value($_POST['add_agi'] ?? null)) $Character->setAgility($_POST['add_agi']);
			if(check_value($_POST['add_vit'] ?? null)) $Character->setVitality($_POST['add_vit']);
			if(check_value($_POST['add_ene'] ?? null)) $Character->setEnergy($_POST['add_ene']);
			if(check_value($_POST['add_com'] ?? null)) $Character->setCommand($_POST['add_com']);
			$Character->CharacterAddStats();
		} catch(Exception $ex) {
			message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		}
	}
	
	echo '<div class="mu-usercp-actions">';
		echo '<div class="mu-usercp-header">';
			echo '<div class="mu-usercp-icon"><i class="fa-solid fa-plus"></i></div>';
			echo '<div>';
				echo '<div class="mu-usercp-title">'.lang('module_titles_txt_25').'</div>';
				echo '<div class="mu-usercp-desc">Add stat points to your characters.</div>';
			echo '</div>';
		echo '</div>';
		
		echo '<div class="mu-usercp-grid">';
		foreach($AccountCharacters as $thisCharacter) {
			$characterData = $Character->CharacterData($thisCharacter);
			if(!is_array($characterData)) continue;
			$characterIMG = $Character->GenerateCharacterClassAvatar($characterData[$classCol] ?? 0);
			
			echo '<div class="mu-usercp-card">';
				echo '<div class="mu-usercp-char">';
					echo '<div class="mu-usercp-avatar">'.$characterIMG.'</div>';
					$safeName = htmlspecialchars((string)($characterData[$nameCol] ?? ''), ENT_QUOTES, 'UTF-8');
					echo '<div class="mu-usercp-char-name">'.$safeName.'</div>';
				echo '</div>';
				echo '<div class="mu-usercp-stats">';
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-star"></i> Points <span class="val">'.number_format((float)($characterData[$pointsCol] ?? 0)).'</span></span>';
				echo '</div>';
				echo '<form action="" method="post">';
					if(function_exists('csrf_field')) echo csrf_field();
					echo '<input type="hidden" name="character" value="'.$safeName.'"/>';
					echo '<div class="mu-addstats-fields">';
						echo '<div class="mu-addstats-field">';
							echo '<label>STR <span class="cur">'.$characterData[$strCol].'</span></label>';
							echo '<input type="number" class="form-control" min="1" step="1" max="'.$maxStats.'" name="add_str" placeholder="0">';
						echo '</div>';
						echo '<div class="mu-addstats-field">';
							echo '<label>AGI <span class="cur">'.$characterData[$agiCol].'</span></label>';
							echo '<input type="number" class="form-control" min="1" step="1" max="'.$maxStats.'" name="add_agi" placeholder="0">';
						echo '</div>';
						echo '<div class="mu-addstats-field">';
							echo '<label>VIT <span class="cur">'.$characterData[$vitCol].'</span></label>';
							echo '<input type="number" class="form-control" min="1" step="1" max="'.$maxStats.'" name="add_vit" placeholder="0">';
						echo '</div>';
						echo '<div class="mu-addstats-field">';
							echo '<label>ENE <span class="cur">'.$characterData[$eneCol].'</span></label>';
							echo '<input type="number" class="form-control" min="1" step="1" max="'.$maxStats.'" name="add_ene" placeholder="0">';
						echo '</div>';
						if(isset($columns['cmd']) && isset($characterData[$columns['cmd']]) && in_array($characterData[$classCol], $custom['character_cmd'] ?? [])) {
							echo '<div class="mu-addstats-field">';
								echo '<label>CMD <span class="cur">'.$characterData[$columns['cmd']].'</span></label>';
								echo '<input type="number" class="form-control" min="1" step="1" max="'.$maxStats.'" name="add_com" placeholder="0">';
							echo '</div>';
						}
					echo '</div>';
					echo '<button name="submit" value="submit" class="mu-usercp-btn"><i class="fa-solid fa-plus"></i> '.lang('addstats_txt_8',true).'</button>';
				echo '</form>';
			echo '</div>';
		}
		echo '</div>';
		
		echo '<div class="mu-usercp-requirements">';
			echo '<div class="mu-req-title"><i class="fa-solid fa-circle-info"></i> Requirements</div>';
			if(mconfig('required_level') > 0) echo '<p>'.langf('addstats_txt_11', array('<span class="mu-req-val">'.number_format(mconfig('required_level')).'</span>')).'</p>';
			if(mconfig('required_master_level') > 0) echo '<p>'.langf('addstats_txt_10', array('<span class="mu-req-val">'.number_format(mconfig('required_master_level')).'</span>')).'</p>';
			if(mconfig('zen_cost') > 0) echo '<p>'.langf('addstats_txt_9', array('<span class="mu-req-val">'.number_format(mconfig('zen_cost')).'</span>')).'</p>';
			echo '<p>'.langf('addstats_txt_12', array('<span class="mu-req-val">'.number_format(mconfig('max_stats')).'</span>')).'</p>';
			if(mconfig('minimum_limit') > 0) echo '<p>'.langf('addstats_txt_13', array('<span class="mu-req-val">'.number_format(mconfig('minimum_limit')).'</span>')).'</p>';
		echo '</div>';
	echo '</div>';
	
} catch(Exception $ex) {
	message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

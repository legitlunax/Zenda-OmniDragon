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

echo '<div class="page-title">'.lang('module_titles_txt_18',true).'</div>';

try {
	
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
	$Character = new Character();
	// The character columns are owned by the character service and resolved
	// from the authority in force: an activated draft owns them and refuses
	// one it did not review, and a legacy installation keeps its profile
	// identifiers.
	$columns = $Character->characterColumns(['class','name','level','str','agi','vit','ene','cmd']);
	$classCol = $columns['class'];
	$nameCol = $columns['name'];
	$levelCol = $columns['level'];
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
			$Character->CharacterResetStats();
		} catch(Exception $ex) {
			message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		}
	}
	
	echo '<div class="mu-usercp-actions">';
		echo '<div class="mu-usercp-header">';
			echo '<div class="mu-usercp-icon"><i class="fa-solid fa-arrows-rotate"></i></div>';
			echo '<div>';
				echo '<div class="mu-usercp-title">'.lang('module_titles_txt_18',true).'</div>';
				echo '<div class="mu-usercp-desc">Reset the stat points of a character.</div>';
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
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-arrow-up"></i> Level <span class="val">'.($characterData[$levelCol] ?? 1).'</span></span>';
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-gauge-high"></i> STR <span class="val">'.number_format((float)($characterData[$strCol] ?? 0)).'</span></span>';
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-gauge-high"></i> AGI <span class="val">'.number_format((float)($characterData[$agiCol] ?? 0)).'</span></span>';
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-gauge-high"></i> VIT <span class="val">'.number_format((float)($characterData[$vitCol] ?? 0)).'</span></span>';
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-gauge-high"></i> ENE <span class="val">'.number_format((float)($characterData[$eneCol] ?? 0)).'</span></span>';
					if(isset($columns['cmd']) && isset($characterData[$columns['cmd']]) && in_array($characterData[$classCol] ?? null, $custom['character_cmd'] ?? [])) {
						echo '<span class="mu-usercp-stat"><i class="fa-solid fa-gauge-high"></i> CMD <span class="val">'.number_format((float)$characterData[$columns['cmd']]).'</span></span>';
					}
				echo '</div>';
				echo '<form action="" method="post">';
					if(function_exists('csrf_field')) echo csrf_field();
					echo '<input type="hidden" name="character" value="'.$safeName.'"/>';
					echo '<button name="submit" value="submit" class="mu-usercp-btn"><i class="fa-solid fa-arrows-rotate"></i> '.lang('resetstats_txt_8',true).'</button>';
				echo '</form>';
			echo '</div>';
		}
		echo '</div>';
		
		echo '<div class="mu-usercp-requirements">';
			echo '<div class="mu-req-title"><i class="fa-solid fa-circle-info"></i> Requirements</div>';
			if(mconfig('zen_cost') > 0) echo '<p>'.langf('resetstats_txt_9', array('<span class="mu-req-val">'.number_format(mconfig('zen_cost')).'</span>')).'</p>';
		echo '</div>';
	echo '</div>';
	
} catch(Exception $ex) {
	message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

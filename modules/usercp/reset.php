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

echo '<div class="page-title">'.lang('module_titles_txt_12',true).'</div>';

try {
	
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
	$Character = new Character();
	// The character columns are owned by the character service and resolved
	// from the authority in force: an activated draft owns them and refuses
	// one it did not review, and a legacy installation keeps its profile
	// identifiers.
	$columns = $Character->characterColumns(['class','name','level','zen','resets']);
	$classCol = $columns['class'];
	$nameCol = $columns['name'];
	$levelCol = $columns['level'];
	$zenCol = $columns['zen'];
	$AccountCharacters = $Character->AccountCharacter($_SESSION['username']);
	if(!is_array($AccountCharacters)) throw new Exception(lang('error_46',true));
	
	if(check_value($_POST['submit'] ?? null)) {
		try {
			if(function_exists('csrf_validate') && !csrf_validate()) throw new DomainException('Invalid security token. Reload the page and try again.');
			$Character->setUserid($_SESSION['userid']);
			$Character->setUsername($_SESSION['username']);
			$Character->setCharacter($_POST['character'] ?? null);
			$Character->CharacterReset();
		} catch(Exception $ex) {
			message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		}
	}
	
	echo '<div class="mu-usercp-actions">';
		echo '<div class="mu-usercp-header">';
			echo '<div class="mu-usercp-icon"><i class="fa-solid fa-rotate-right"></i></div>';
			echo '<div>';
				echo '<div class="mu-usercp-title">'.lang('module_titles_txt_12',true).'</div>';
				echo '<div class="mu-usercp-desc">Select a character to perform a reset.</div>';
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
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-coins"></i> Zen <span class="val">'.number_format((float)($characterData[$zenCol] ?? 0)).'</span></span>';
					$resetsCount = isset($columns['resets']) && isset($characterData[$columns['resets']]) ? $characterData[$columns['resets']] : ($characterData['ResetCount'] ?? $characterData['Resets'] ?? 0);
					echo '<span class="mu-usercp-stat"><i class="fa-solid fa-arrows-rotate"></i> Resets <span class="val">'.number_format((float)$resetsCount).'</span></span>';
				echo '</div>';
				echo '<form action="" method="post">';
					if(function_exists('csrf_field')) echo csrf_field();
					echo '<input type="hidden" name="character" value="'.$safeName.'"/>';
					echo '<button name="submit" value="submit" class="mu-usercp-btn"><i class="fa-solid fa-rotate-right"></i> '.lang('resetcharacter_txt_5',true).'</button>';
				echo '</form>';
			echo '</div>';
		}
		echo '</div>';
		
		echo '<div class="mu-usercp-requirements">';
			echo '<div class="mu-req-title"><i class="fa-solid fa-circle-info"></i> Requirements</div>';
			if(mconfig('required_level') >= 1) echo '<p>'.langf('resetcharacter_txt_6', array('<span class="mu-req-val">'.number_format(mconfig('required_level')).'</span>')).'</p>';
			if(mconfig('zen_cost') >= 1) echo '<p>'.langf('resetcharacter_txt_7', array('<span class="mu-req-val">'.number_format(mconfig('zen_cost')).'</span>')).'</p>';
			if(mconfig('credit_cost') >= 1) echo '<p>'.langf('resetcharacter_txt_9', array('<span class="mu-req-val">'.number_format(mconfig('credit_cost')).'</span>')).'</p>';
			if(mconfig('maximum_resets') >= 1) echo '<p>'.langf('resetcharacter_txt_10', array('<span class="mu-req-val">'.number_format(mconfig('maximum_resets')).'</span>')).'</p>';
			if(mconfig('credit_reward') >= 1) echo '<p>'.langf('resetcharacter_txt_8', array('<span class="mu-req-val">'.number_format(mconfig('credit_reward')).'</span>')).'</p>';
			if(mconfig('clear_inventory') == 1) echo '<p>'.lang('resetcharacter_txt_11').'</p>';
		echo '</div>';
	echo '</div>';
	
} catch(Exception $ex) {
	message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

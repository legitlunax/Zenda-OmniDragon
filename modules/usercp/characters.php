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

echo '<header class="card__header card__header--has-filter">
								<h4>My characters</h4>
							</header>
                            <br>';
try {
	
	
	$Character = new Character();
	// The character columns are owned by the character service and resolved
	// from the authority in force: an activated draft owns them and refuses
	// one it did not review, and a legacy installation keeps its profile
	// identifiers.
	$columns = $Character->characterColumns(['class','name','level','str','agi','vit','ene','resets','cmd']);
	$classCol = $columns['class'];
	$nameCol = $columns['name'];
	$levelCol = $columns['level'];
	$strCol = $columns['str'];
	$agiCol = $columns['agi'];
	$vitCol = $columns['vit'];
	$eneCol = $columns['ene'];
	$AccountCharacters = $Character->AccountCharacter($_SESSION['username']);
	if(!is_array($AccountCharacters)) throw new Exception(lang('error_46',true));

	if(check_value($_POST['submit'] ?? null) && check_value($_POST['Character'] ?? null)) {
		try {
			if(function_exists('csrf_validate') && !csrf_validate()) throw new DomainException('Invalid request token. Reload the page and try again.');
			$Character->SetMainCharacter($_SESSION['username'],$_POST['Character']);
		} catch(Exception $ex) {
			message('error', $ex->getMessage());
		}
	}
	
	echo '<div class="table-responsive"><table class="table myaccount-table">';
		echo '<tr>';
			echo '<td></td>';
			echo '<td>'.lang('resetstats_txt_1',true).'</td>';
			echo '<td>'.lang('resetstats_txt_2',true).'</td>';
			echo '<td>Resets</td>';
			echo '<td>'.lang('resetstats_txt_3',true).'</td>';
			echo '<td>'.lang('resetstats_txt_4',true).'</td>';
			echo '<td>'.lang('resetstats_txt_5',true).'</td>';
			echo '<td>'.lang('resetstats_txt_6',true).'</td>';
			echo '<td>'.lang('resetstats_txt_7',true).'</td>';
			echo '<td>Action</td>';
		echo '</tr>';
		
		$CharMain = $Character->AccountCharacterMain($_SESSION['username']);
		$idcCol = defined('_CLMN_GAMEIDC_') ? constant('_CLMN_GAMEIDC_') : 'GameIDC';
		$mainCharName = is_array($CharMain) ? ($CharMain[$idcCol] ?? '') : '';

		foreach($AccountCharacters as $thisCharacter) {
			$characterData = $Character->CharacterData($thisCharacter);
			if(!is_array($characterData)) continue;
			$characterIMG = $Character->GenerateCharacterClassAvatar($characterData[$classCol] ?? 0);
			$isMain = ($mainCharName === ($characterData[$nameCol] ?? ''));
			$Classbg = $isMain ? 'classmain' : 'classnormal';
			$safeName = htmlspecialchars((string)($characterData[$nameCol] ?? ''), ENT_QUOTES, 'UTF-8');
			echo '<tr class="'.$Classbg.'">';
				echo '<td class="imgfixcharacters">'.$characterIMG.'</td>';
				echo '<td>'.$safeName.'</td>';
				echo '<td>'.(int)($characterData[$levelCol] ?? 0).'</td>';
				$resetsVal = isset($columns['resets']) && isset($characterData[$columns['resets']]) ? $characterData[$columns['resets']] : ($characterData['ResetCount'] ?? $characterData['Resets'] ?? 0);
				echo '<td>'.(int)$resetsVal.'</td>';
				echo '<td>'.number_format((float)($characterData[$strCol] ?? 0)).'</td>';
				echo '<td>'.number_format((float)($characterData[$agiCol] ?? 0)).'</td>';
				echo '<td>'.number_format((float)($characterData[$vitCol] ?? 0)).'</td>';
				echo '<td>'.number_format((float)($characterData[$eneCol] ?? 0)).'</td>';
				$cmdVal = (isset($columns['cmd']) && isset($characterData[$columns['cmd']])) ? number_format((float)$characterData[$columns['cmd']]) : '-';
				echo '<td>'.$cmdVal.'</td>';
				
				echo '<td>';
				if ($isMain) {
					echo '<button class="btn btn-success" disabled>Main Character</button>';	
				} else {
					echo '<form action="" method="post" style="display:inline-block;margin:0;">';
					if(function_exists('csrf_field')) echo csrf_field();
					echo '<input type="hidden" name="Character" value="'.$safeName.'"/>';
					echo '<button name="submit" value="submit" class="btn btn-primary">Make main</button>';
					echo '</form>';
				}
				echo '</td>';
			echo '</tr>';

		}
	echo '</table></div>';
	
	
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}

<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

if(!isLoggedIn()) redirect(1,'login');

echo '<div class="page-title"><span>'.lang('module_titles_txt_28',true).'</span></div>';

try {
	
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
    $service = backend()->services()->get('commerce.buyzen');
    $commerceApi = backend()->services()->get('commerce.api');
    $settings = backend()->config()->xml('usercp.buyzen') ?? [];
    $maxZen = (int)$settings['max_zen'];
    $exchangeRatio = (int)$settings['exchange_ratio'];
    $buyOptions = \WebEngine\Backend\Commerce\BuyZen::options($settings);
    // The character list comes from the Commerce Core gateway, not from a query.
    $AccountCharacters = array_column($commerceApi->currencies()->characters((string)$_SESSION['username']), 'name');
    if(!$AccountCharacters) throw new DomainException(lang('error_46',true));
    if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            if(!csrf_validate() || !is_string($_POST['request_id'] ?? null) || !is_string($_SESSION['buyzen_request_id'] ?? null) || !hash_equals($_SESSION['buyzen_request_id'],$_POST['request_id'])) throw new DomainException('Invalid request. Reload the page.');
            unset($_SESSION['buyzen_request_id']);
            if(!is_string($_POST['character'] ?? null)) throw new DomainException(lang('error_25',true));
            $char = trim((string)$_POST['character']);
            if(!in_array($char, $AccountCharacters, true)) throw new DomainException(lang('error_25',true));
            $zen = $service->purchase((string)$_SESSION['username'], $char, $_POST['credits'] ?? null, $_POST['request_id']);
            message('success', lang('success_21',true));
            message('info', number_format($zen).lang('buyzen_txt_2',true).htmlspecialchars($char,ENT_QUOTES,'UTF-8'));
        } catch(Throwable $error) {
            message('error', $error instanceof DomainException ? htmlspecialchars($error->getMessage(),ENT_QUOTES,'UTF-8') : 'Zen exchange is unavailable. Contact support.');
        }
    }
    $_SESSION['buyzen_request_id'] = bin2hex(random_bytes(24));
    echo '<form class="form-horizontal" action="" method="post">'.csrf_field().'<input type="hidden" name="request_id" value="'.$_SESSION['buyzen_request_id'].'">';
		echo '<div class="panel panel-general">';
			echo '<div class="panel-body">';
				echo '<div class="row">';
					echo '<div class="col-xs-4 text-center">'.lang('buyzen_txt_3',true).'</div>';
					echo '<div class="col-xs-4 text-center">'.lang('buyzen_txt_4',true).'</div>';
				echo '</div>';
				echo '<div class="row">';
					echo '<div class="col-xs-4 text-center">';
						echo '<select name="character" class="form-control">';
							foreach($AccountCharacters as $char) {
								echo '<option value="'.htmlspecialchars($char,ENT_QUOTES,'UTF-8').'">'.htmlspecialchars($char,ENT_QUOTES,'UTF-8').'</option>';
							}
						echo '</select>';
					echo '</div>';
					echo '<div class="col-xs-4 text-center">';
						echo '<select name="credits" class="form-control">';
							foreach($buyOptions as $creditValue) {
								$zenValue = $creditValue*$exchangeRatio;
								if($zenValue > $maxZen) continue;
								
								echo '<option value="'.$creditValue.'">'.number_format($zenValue).' - '.$creditValue.' '.lang('buyzen_txt_6',true).'</option>';
							}
							
						echo '</select>';
					echo '</div>';
					echo '<div class="col-xs-4 text-center">';
						echo '<button name="submit" value="submit" class="btn btn-primary">'.lang('buyzen_txt_5',true).'</button>';
					echo '</div>';
				echo '</div>';
			echo '</div>';
		echo '</div>';
	echo '</form>';
	
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}

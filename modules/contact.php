<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.0.9.8
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2017 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

echo '<div class="page-title"><span>'.lang('module_titles_txt_26',true).'</span></div>';

try {
	
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
	if(check_value($_POST['submit'] ?? null)) {
		try {
			if(function_exists('csrf_validate') && !csrf_validate()) throw new DomainException('Invalid security token. Reload the page and try again.');
			if(!check_value($_POST['contact_email'] ?? null)) throw new Exception(lang('error_41',true));
			if(!check_value($_POST['contact_message'] ?? null)) throw new Exception(lang('error_41',true));
			if(!Validator::Email($_POST['contact_email'])) throw new Exception(lang('error_9',true));
			if(!Validator::Length($_POST['contact_message'], 300, 10)) throw new Exception(lang('error_57',true));
			
			$email = new Email();
			$email->setSubject(mconfig('subject'));
			$email->setFrom($_POST['contact_email'], 'Contact Form');
			$email->setMessage($_POST['contact_message']);
			$email->addAddress(mconfig('sendto'));
			$email->send();

			message('success', lang('success_22',true));
		} catch(Exception $ex) {
			message('error', $ex->getMessage());
		}
	}

	echo '<div class="panel panel-general">';
		echo '<div class="panel-body">';
			echo '<form action="" method="post">';
				if(function_exists('csrf_field')) echo csrf_field();
				echo '<div class="form-group">';
					echo '<label for="contactInput1">'.lang('contactus_txt_1',true).'</label>';
					echo '<input type="email" class="form-control" id="contactInput1" name="contact_email" value="'.(isset($_POST['contact_email']) ? htmlspecialchars((string)$_POST['contact_email'], ENT_QUOTES, 'UTF-8') : '').'">';
				echo '</div>';
				echo '<div class="form-group">';
					echo '<label for="contactInput2">'.lang('contactus_txt_2',true).'</label>';
					echo '<textarea class="form-control mu-contact-style-001" id="contactInput2"  name="contact_message">'.(isset($_POST['contact_message']) ? htmlspecialchars((string)$_POST['contact_message'], ENT_QUOTES, 'UTF-8') : '').'</textarea>';
				echo '</div>';
				echo '<button type="submit" name="submit" value="submit" class="btn btn-primary">'.lang('contactus_txt_3',true).'</button>';
			echo '</form>';
		echo '</div>';
	echo '</div>';

} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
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

if(isLoggedIn()) redirect();

echo '<div class="page-title"><span>'.lang('module_titles_txt_15',true).'</span></div>';

try {

	if(!mconfig('active')) throw new Exception(lang('error_47',true));

	// A recovery link carries the account id and the delivered single-use
	// token. The address is never part of the link.
	$recoveryUser = isset($_GET['ui']) ? (string)$_GET['ui'] : '';
	$recoveryEmail = isset($_GET['ue']) ? (string)$_GET['ue'] : '';
	$recoveryToken = isset($_GET['key']) ? (string)$_GET['key'] : '';

	if(check_value($recoveryUser) && check_value($recoveryToken)) {

		# recovery link: the member chooses the new password
		$Account = new Account();
		$Account->passwordRecoveryVerificationProcess($recoveryUser, $recoveryEmail, $recoveryToken);
		$completed = false;
		if(check_value($_POST['webenginePassword_submit'])) {
			try {
				if(!csrf_validate()) throw new Exception(lang('error_31',true));
				$Account->passwordRecoveryCompleteProcess($recoveryUser, $recoveryEmail, $recoveryToken,
					isset($_POST['webenginePassword_new']) ? $_POST['webenginePassword_new'] : '',
					isset($_POST['webenginePassword_confirm']) ? $_POST['webenginePassword_confirm'] : '');
				$completed = true;
			} catch (Exception $ex) {
				message('error', $ex->getMessage());
			}
		}

		if($completed) {
			?>
			<div class="page-content mu-forgotpassword-style-002" >
				<div class="row">
					<div class="col-12 col-sm-10 col-md-8 mx-auto py-4">
						<a class="btn btn-primary px-4" href="<?php echo htmlspecialchars(websiteUrl('login'),ENT_QUOTES,'UTF-8'); ?>"><?php echo lang('login_txt_3',true); ?></a>
					</div>
				</div>
			</div>
			<?php
		} else {
			?>
			<div class="page-content mu-forgotpassword-style-002" >
				<div class="row">
					<div class="col-12 col-sm-10 col-md-8 mx-auto py-4">
						<form class="form-horizontal needs-validation" action="" method="post">
							<?php echo csrf_field(); ?>
							<input type="hidden" name="webenginePassword_submit" value="submit">

							<!-- New Password -->
							<div class="mb-3 row align-items-center">
								<label class="col-sm-4 col-form-label text-sm-end fw-bold" for="webenginePasswordNew">
									<?php echo lang('changepassword_txt_2',true); ?>
								</label>
								<div class="col-sm-8">
									<input type="password" class="form-control" id="webenginePasswordNew" name="webenginePassword_new" autocomplete="new-password" required>
								</div>
							</div>

							<!-- Confirm Password -->
							<div class="mb-3 row align-items-center">
								<label class="col-sm-4 col-form-label text-sm-end fw-bold" for="webenginePasswordConfirm">
									<?php echo lang('changepassword_txt_3',true); ?>
								</label>
								<div class="col-sm-8">
									<input type="password" class="form-control" id="webenginePasswordConfirm" name="webenginePassword_confirm" autocomplete="new-password" required>
								</div>
							</div>

							<!-- Submit Button Row -->
							<div class="row">
								<div class="col-sm-8 offset-sm-4">
									<button type="submit" name="webenginePassword_submit" value="submit" class="btn btn-primary px-4">
										<?php echo lang('changepassword_txt_4',true); ?>
									</button>
								</div>
							</div>

						</form>
					</div>
				</div>
				<div class="mu-forgotpassword-style-001" ></div>
			</div>
			<?php
		}

	} else {

		# form submit
		if(check_value($_POST['webengineEmail_submit'])) {
			try {
				if(!csrf_validate()) throw new Exception(lang('error_31',true));
				$Account = new Account();
				$Account->passwordRecoveryProcess($_POST['webengineEmail_current'], $_SERVER['REMOTE_ADDR']);
			} catch (Exception $ex) {
				message('error', $ex->getMessage());
			}
		}

		// Drop out of PHP to render clean HTML inside fixed page-content wrapper
		?>
		<div class="page-content mu-forgotpassword-style-002" >
			<div class="row">
				<div class="col-12 col-sm-10 col-md-8 mx-auto py-4">
					<form class="form-horizontal needs-validation" action="" method="post">
						<?php echo csrf_field(); ?>

						<!-- Email Input Group -->
						<div class="mb-3 row align-items-center">
							<label die="webengineEmail" class="col-sm-4 col-form-label text-sm-end fw-bold">
								<?php echo lang('forgotpass_txt_1', true); ?>
							</label>
							<div class="col-sm-8">
								<input type="text" class="form-control" id="webengineEmail" name="webengineEmail_current" required>
							</div>
						</div>

						<!-- Submit Button Row -->
						<div class="row">
							<div class="col-sm-8 offset-sm-4">
								<button type="submit" name="webengineEmail_submit" value="submit" class="btn btn-primary px-4">
									<?php echo lang('forgotpass_txt_2', true); ?>
								</button>
							</div>
						</div>

					</form>
				</div>
			</div>
			<div class="mu-forgotpassword-style-001" ></div>
		</div>
		<?php
	}

} catch(Exception $ex) {
	message('error', $ex->getMessage());
}

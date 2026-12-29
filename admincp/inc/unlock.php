<?php if(!defined('access')||access!=='admincp')exit; ?>
<section class="admin-config-unlock card"><div class="card-body">
    <span class="admin-config-eyebrow">Protected administration</span>
    <h1><?php echo !empty($admincpPinEnabled) ? 'Confirm your password &amp; PIN' : 'Confirm your password'; ?></h1>
    <p>Unlock AdminCP for <?php echo admincp_e(\WebEngine\Backend\Security\AdminElevation::lifetimeLabel()); ?>.<?php if(!empty($admincpPinEnabled)): ?> A custom security PIN is enabled for this account.<?php endif; ?> Your player account stays signed in when administration locks.</p>
    <?php if($admincpSecurityError!==''): ?><div class="alert alert-danger" role="alert"><?php echo admincp_e($admincpSecurityError); ?></div><?php endif; ?>
    <form method="post" action="<?php echo admincp_e(admincp_base($admincpModule)); ?>">
        <?php echo csrf_field(); ?>
        <label for="admincp-account">Account</label><input class="form-control" id="admincp-account" value="<?php echo admincp_e($_SESSION['username']); ?>" autocomplete="username" readonly>
        <label for="admincp-password">Password</label><input class="form-control" type="password" id="admincp-password" name="admincp_password" autocomplete="current-password" maxlength="128" required autofocus>
        <?php if(!empty($admincpPinEnabled)): ?>
        <label for="admincp-pin">Security PIN</label><input class="form-control" type="password" id="admincp-pin" name="admincp_pin" autocomplete="off" maxlength="<?php echo (int)\WebEngine\Backend\Security\AdminPin::MAX_LENGTH; ?>" placeholder="Letters, numbers, or symbols" required>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit" name="admincp_confirm" value="1">Unlock administration</button>
    </form>
</div></section>

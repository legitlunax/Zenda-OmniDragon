<?php
require_once dirname(__DIR__).'/includes/backend/src/Localization/Catalog.php';
require_once dirname(__DIR__, 1).'/includes/classes/class.sitebranding.php';
if(isLoggedIn()) redirect();

$a = \WebEngine\Backend\Localization\Catalog::runtime()->group('login');

$savedCopy = \WebEngine\Backend\Localization\Catalog::runtime()->group('saved-accounts');
$ae = function($value){ return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$sessionRefreshMessage=\WebEngine\Backend\Localization\Catalog::runtime()->group('session')['refresh'];

try {
    if(!mconfig('active')) throw new Exception(lang('error_47',true));
    if(!check_value($_SESSION['mu_js_token'] ?? null)) $_SESSION['mu_js_token'] = bin2hex(random_bytes(16));
    $clientIp = check_value($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $attemptKey = 'login_'.hash('sha256', $clientIp);
    $attempts = (int)($_SESSION[$attemptKey.'_n'] ?? 0);
    $firstAttempt = (int)($_SESSION[$attemptKey.'_t'] ?? 0);
    if($firstAttempt > 0 && (time() - $firstAttempt) > 900) { $attempts=0; $firstAttempt=0; }
    if(check_value($_POST['webengineLogin_submit'] ?? null)) {
        try {
            if(!csrf_validate()) throw new Exception('Invalid security token. Please refresh the page and try again.');
            if($attempts >= 10) throw new Exception('Too many login attempts from your connection. Please wait 15 minutes and try again.');
            $_SESSION[$attemptKey.'_n'] = $attempts + 1;
            $_SESSION[$attemptKey.'_t'] = $firstAttempt > 0 ? $firstAttempt : time();
            $userLogin = new login();
            $userLogin->validateLogin($_POST['webengineLogin_user'], $_POST['webengineLogin_pwd']);
        } catch(Exception $ex) { message('error',$ex->getMessage()); }
    }
    $jsToken = $_SESSION['mu_js_token'];
?>
<section class="zauth">
    <div class="zauth-form">
        <div class="zauth-brand"><i class="fa-solid fa-shield-halved"></i><span><?php echo SiteBranding::html(); ?><small><?php echo $ae($a['eyebrow']); ?></small></span></div>
        <header><span><?php echo $ae($a['eyebrow']); ?></span><h1><?php echo $ae($a['title']); ?></h1><p><?php echo $ae($a['intro']); ?></p></header>
        <section class="mu-saved-accounts" id="mu-saved-accounts" hidden>
            <label for="mu-saved-account"><?php echo $ae($savedCopy['title']); ?></label>
            <div class="mu-saved-controls"><select id="mu-saved-account" data-placeholder="<?php echo $ae($savedCopy['choose']); ?>" aria-label="<?php echo $ae($savedCopy['title']); ?>"></select><button type="button" id="mu-forget-account" disabled><?php echo $ae($savedCopy['forget']); ?></button></div>
        </section>
        <form method="post" action="" id="mu-login-form" data-auth-session-url="<?php echo $ae(__BASE_URL__.'api/v1/session'); ?>" data-auth-session-error="<?php echo $ae($sessionRefreshMessage); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="mu_tk" id="mu_tk"><input type="hidden" name="mu_ts" id="mu_ts">
            <label for="webengineLogin1"><?php echo $ae($a['user']); ?></label>
            <div class="zauth-control"><i class="fa-solid fa-user"></i><input id="webengineLogin1" name="webengineLogin_user" type="text" required maxlength="10" autocomplete="username" placeholder="<?php echo $ae($a['user']); ?>"></div>
            <small class="zauth-help"><?php echo $ae($a['user_hint']); ?></small>
            <label for="webengineLogin2"><?php echo $ae($a['password']); ?></label>
            <div class="zauth-control"><i class="fa-solid fa-lock"></i><input id="webengineLogin2" name="webengineLogin_pwd" type="password" required autocomplete="current-password" placeholder="<?php echo $ae($a['password']); ?>"></div>
            <div class="zauth-under"><small><?php echo $ae($a['pass_hint']); ?></small><a href="<?php echo __BASE_URL__; ?>forgotpassword/"><?php echo $ae($a['forgot']); ?></a></div>
            <label class="mu-remember-account"><input type="checkbox" id="mu-remember-account"> <span><?php echo $ae($savedCopy['remember']); ?></span></label>
            <small class="zauth-help" id="mu-account-storage-help" data-unavailable="<?php echo $ae($savedCopy['unavailable']); ?>"><?php echo $ae($savedCopy['help']); ?></small>
            <button class="zauth-submit" type="submit" name="webengineLogin_submit" value="submit"><i class="fa-solid fa-right-to-bracket"></i><?php echo $ae($a['submit']); ?></button>
        </form>
        <div class="zauth-switch"><span><?php echo $ae($a['new']); ?></span><a href="<?php echo __BASE_URL__; ?>register"><?php echo $ae($a['switch']); ?><i class="fa-solid fa-arrow-right"></i></a></div>
    </div>
    <aside><div class="zauth-side-copy"><span><?php echo SiteBranding::html(); ?><?php if (SiteBranding::setting('server_info_season')): ?> · <?php echo $ae(SiteBranding::setting('server_info_season')); ?><?php endif; ?></span><h2><?php echo $ae($a['side']); ?></h2><p><?php echo $ae($a['side_text']); ?></p><div class="zauth-features"><b><i class="fa-solid fa-shield"></i><?php echo $ae($a['secure']); ?></b><b><i class="fa-solid fa-bolt"></i><?php echo $ae($a['fast']); ?></b><b><i class="fa-solid fa-earth-americas"></i><?php echo $ae($a['world']); ?></b></div></div></aside>
</section>
<script>(function(){document.getElementById('mu_tk').value=<?php echo json_encode($jsToken); ?>;document.getElementById('mu_ts').value=Math.floor(Date.now()/1000);})();</script>
<?php $authSessionJs = (defined('__PATH_TEMPLATE_ROOT__') && is_file(__PATH_TEMPLATE_ROOT__ . 'js/auth-session.js')) ? __PATH_TEMPLATE_JS__ . 'auth-session.js?v=1' : __BASE_URL__ . 'templates/default/js/auth-session.js?v=1'; ?>
<script src="<?php echo $ae($authSessionJs); ?>" defer></script>
<?php
} catch(Exception $ex) { message('error',$ex->getMessage()); }

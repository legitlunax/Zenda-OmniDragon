<?php
require_once dirname(__DIR__).'/includes/backend/src/Localization/Catalog.php';
require_once dirname(__DIR__, 1).'/includes/classes/class.sitebranding.php';
if(isLoggedIn()) redirect();

$a = \WebEngine\Backend\Localization\Catalog::runtime()->group('register');
$ae = function($value){ return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$sessionRefreshMessage=\WebEngine\Backend\Localization\Catalog::runtime()->group('session')['refresh'];

try {
    if(!mconfig('active')) throw new Exception(lang('error_17',true));
    if(!check_value($_SESSION['mu_js_token'] ?? null)) $_SESSION['mu_js_token'] = bin2hex(random_bytes(16));
    if(isset($_POST['webengineRegister_submit'])) {
        try {
            if(!csrf_validate()) throw new Exception('Invalid security token. Please refresh the page and try again.');
            $ip = check_value($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
            $rateKey = 'reg_'.hash('sha256',$ip);
            $recent = (int)($_SESSION[$rateKey.'_n'] ?? 0);
            $first = (int)($_SESSION[$rateKey.'_t'] ?? 0);
            if($first > 0 && (time()-$first)>1800){$recent=0;$first=0;}
            if($recent>=3) throw new Exception('You have registered too many accounts from this connection recently. Please try again later.');
            $email=(string)($_POST['webengineRegister_email'] ?? '');
            $username=(string)($_POST['webengineRegister_user'] ?? '');
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new Exception('The email address you entered is not valid.');
            if(!preg_match('/^[a-zA-Z0-9]{4,10}$/',$username)) throw new Exception('The username can only contain 4 to 10 alphanumeric characters.');
            $Account=new Account();
            $Account->registerAccount($username,$_POST['webengineRegister_pwd'],$_POST['webengineRegister_pwdc'],$email);
            $_SESSION[$rateKey.'_n']=$recent+1;
            $_SESSION[$rateKey.'_t']=$first>0?$first:time();
        } catch(Exception $ex){message('error',$ex->getMessage());}
    }
    $jsToken=$_SESSION['mu_js_token'];
?>
<section class="zauth zauth-register">
    <div class="zauth-form">
        <div class="zauth-brand"><i class="fa-solid fa-shield-halved"></i><span><?php echo SiteBranding::html(); ?><small><?php echo $ae($a['eyebrow']); ?></small></span></div>
        <header><span><?php echo $ae($a['eyebrow']); ?></span><h1><?php echo $ae($a['title']); ?></h1><p><?php echo $ae($a['intro']); ?></p></header>
        <form method="post" action="" data-auth-session-url="<?php echo $ae(__BASE_URL__.'api/v1/session'); ?>" data-auth-session-error="<?php echo $ae($sessionRefreshMessage); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="mu_tk" id="mu_tk"><input type="hidden" name="mu_ts" id="mu_ts">
            <div class="zauth-fields">
                <div><label for="webengineRegistration1"><?php echo $ae($a['user']); ?></label><div class="zauth-control"><i class="fa-solid fa-user"></i><input id="webengineRegistration1" name="webengineRegister_user" type="text" minlength="4" maxlength="10" pattern="[A-Za-z0-9]{4,10}" required autocomplete="username" placeholder="<?php echo $ae($a['user']); ?>"></div><small class="zauth-help"><?php echo $ae($a['user_hint']); ?></small></div>
                <div><label for="webengineRegistration4"><?php echo $ae($a['email']); ?></label><div class="zauth-control"><i class="fa-solid fa-envelope"></i><input id="webengineRegistration4" name="webengineRegister_email" type="email" required autocomplete="email" placeholder="<?php echo $ae($a['email']); ?>"></div><small class="zauth-help"><?php echo $ae($a['email_hint']); ?></small></div>
                <div><label for="webengineRegistration2"><?php echo $ae($a['password']); ?></label><div class="zauth-control"><i class="fa-solid fa-lock"></i><input id="webengineRegistration2" name="webengineRegister_pwd" type="password" minlength="4" maxlength="10" required autocomplete="new-password" placeholder="<?php echo $ae($a['password']); ?>"></div><small class="zauth-help"><?php echo $ae($a['pass_hint']); ?></small></div>
                <div><label for="webengineRegistration3"><?php echo $ae($a['confirm']); ?></label><div class="zauth-control"><i class="fa-solid fa-shield-halved"></i><input id="webengineRegistration3" name="webengineRegister_pwdc" type="password" minlength="4" maxlength="10" required autocomplete="new-password" placeholder="<?php echo $ae($a['confirm']); ?>"><span id="passwordMatchIcon"></span></div><small class="zauth-help" id="passwordMatchText"></small></div>
            </div>
            <button class="zauth-submit" type="submit" name="webengineRegister_submit" value="submit"><i class="fa-solid fa-user-plus"></i><?php echo $ae($a['submit']); ?></button>
        </form>
        <div class="zauth-switch"><span><?php echo $ae($a['member']); ?></span><a href="<?php echo __BASE_URL__; ?>login"><?php echo $ae($a['switch']); ?><i class="fa-solid fa-arrow-right"></i></a></div>
    </div>
    <aside><div class="zauth-side-copy"><span><?php echo SiteBranding::html(); ?><?php if (SiteBranding::setting('server_info_season')): ?> · <?php echo $ae(SiteBranding::setting('server_info_season')); ?><?php endif; ?></span><h2><?php echo $ae($a['side']); ?></h2><p><?php echo $ae($a['side_text']); ?></p><div class="zauth-features"><b><i class="fa-solid fa-gem"></i><?php echo $ae($a['free']); ?></b><b><i class="fa-solid fa-flag"></i><?php echo $ae($a['guild']); ?></b><b><i class="fa-solid fa-trophy"></i><?php echo $ae($a['rank']); ?></b></div></div></aside>
</section>
<script>
(function(){document.getElementById('mu_tk').value=<?php echo json_encode($jsToken); ?>;document.getElementById('mu_ts').value=Math.floor(Date.now()/1000);})();
document.addEventListener('DOMContentLoaded',function(){var p=document.getElementById('webengineRegistration2'),c=document.getElementById('webengineRegistration3'),i=document.getElementById('passwordMatchIcon'),t=document.getElementById('passwordMatchText');function check(){if(!p.value&&!c.value){i.innerHTML='';t.textContent='';t.className='zauth-help';return;}var ok=p.value===c.value&&p.value.length>=4;i.innerHTML=ok?'<i class="fa-solid fa-check"></i>':'<i class="fa-solid fa-xmark"></i>';i.className=ok?'is-match':'is-mismatch';t.textContent=ok?<?php echo json_encode($a['match']); ?>:<?php echo json_encode($a['no_match']); ?>;t.className='zauth-help '+(ok?'is-match':'is-mismatch');}p.addEventListener('input',check);c.addEventListener('input',check);});
</script>
<?php $authSessionJs = (defined('__PATH_TEMPLATE_ROOT__') && is_file(__PATH_TEMPLATE_ROOT__ . 'js/auth-session.js')) ? __PATH_TEMPLATE_JS__ . 'auth-session.js?v=1' : __BASE_URL__ . 'templates/default/js/auth-session.js?v=1'; ?>
<script src="<?php echo $ae($authSessionJs); ?>" defer></script>
<?php
} catch(Exception $ex){message('error',$ex->getMessage());}

<?php
require_once dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php';
if (!defined('access')) exit;
$newPlayerCopy = \WebEngine\Backend\PublicSite\Copy::get('welcome',$homeLocale);
$newPlayerSignedIn = isLoggedIn();
$newPlayerAccount = $newPlayerSignedIn ? (string)($_SESSION['username'] ?? '') : '';
// The homepage form posts to the login route, so the module keeps ownership of
// CSRF, attempt throttling and session regeneration instead of duplicating them.
$newPlayerLoginCopy = \WebEngine\Backend\Localization\Catalog::runtime()->group('login',$homeLocale);
$newPlayerSessionCopy = \WebEngine\Backend\Localization\Catalog::runtime()->group('session',$homeLocale);
$welcomeOnline = max(0, (int)$online_players);
$welcomeCapacity = max(0, (int)config('maximum_online', true));
$newPlayerLinks = array_map(
    static fn(array $step): array => [$step['key'], $step['icon'], $step['route']],
    \WebEngine\Backend\PublicSite\Presentation::instance()->journeySteps($newPlayerSignedIn)
);
// Signing in and registering now live beside the form, so their journey rows
// are dropped from the shortcut list below it.
$newPlayerLinks = array_values(array_filter(
    $newPlayerLinks,
    static fn(array $step): bool => !in_array($step[0], ['login','register'], true)
));
?>
<article class="gb-home-card gb-new-players gb-account-card">
    <header><h2><i class="fa-solid <?php echo $newPlayerSignedIn?'fa-user-shield':'fa-compass'; ?>" aria-hidden="true"></i><?php echo $he($newPlayerSignedIn?$newPlayerCopy['member_title']:$newPlayerCopy['title']); ?></h2></header>
    <div class="gb-welcome-online">
        <div class="gb-welcome-online-heading"><span><i class="fa-solid fa-users" aria-hidden="true"></i><?php echo $he($newPlayerCopy['online']); ?></span><strong><?php echo number_format($welcomeOnline); ?><?php if($welcomeCapacity > 0): ?><small> / <?php echo number_format($welcomeCapacity); ?></small><?php endif; ?></strong></div>
        <?php if($welcomeCapacity > 0): ?><meter class="gb-welcome-online-meter" min="0" max="<?php echo $welcomeCapacity; ?>" value="<?php echo min($welcomeOnline, $welcomeCapacity); ?>" aria-label="<?php echo $he($newPlayerCopy['online']); ?>"><?php echo $welcomeOnline.' / '.$welcomeCapacity; ?></meter><?php endif; ?>
    </div>
    <?php if($newPlayerSignedIn): ?>
    <div class="gb-account-panel">
        <span class="gb-account-avatar" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
        <div class="gb-account-identity"><small><?php echo $he($newPlayerCopy['signed_in_as']); ?></small><strong><?php echo $he($newPlayerAccount); ?></strong></div>
    </div>
    <?php else: ?>
    <form class="gb-login-form" method="post" action="<?php echo $he(__BASE_URL__.'login/'); ?>" data-auth-session-url="<?php echo $he(__BASE_URL__.'api/v1/session'); ?>" data-auth-session-error="<?php echo $he($newPlayerSessionCopy['refresh']??''); ?>">
        <?php echo csrf_field(); ?>
        <label class="gb-login-label" for="gbLoginUser"><?php echo $he($newPlayerLoginCopy['user']); ?></label>
        <div class="gb-login-control"><i class="fa-solid fa-user" aria-hidden="true"></i><input id="gbLoginUser" name="webengineLogin_user" type="text" required maxlength="10" autocomplete="username" placeholder="<?php echo $he($newPlayerLoginCopy['user']); ?>"></div>
        <label class="gb-login-label" for="gbLoginPassword"><?php echo $he($newPlayerLoginCopy['password']); ?></label>
        <div class="gb-login-control"><i class="fa-solid fa-lock" aria-hidden="true"></i><input id="gbLoginPassword" name="webengineLogin_pwd" type="password" required autocomplete="current-password" placeholder="<?php echo $he($newPlayerLoginCopy['password']); ?>"></div>
        <button class="gb-login-submit" type="submit" name="webengineLogin_submit" value="submit"><span><?php echo $he($newPlayerLoginCopy['submit']); ?></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        <div class="gb-login-links">
            <a href="<?php echo __BASE_URL__; ?>forgotpassword/"><?php echo $he($newPlayerLoginCopy['forgot']); ?></a>
            <a class="gb-login-register" href="<?php echo __BASE_URL__; ?>register/"><?php echo $he($newPlayerCopy['register_now']); ?></a>
        </div>
    </form>
    <?php endif; ?>
    <nav class="gb-new-player-links" aria-label="<?php echo $he($newPlayerCopy['title']); ?>">
        <?php foreach ($newPlayerLinks as [$key,$icon,$route]): ?>
        <a href="<?php echo $he(__BASE_URL__.$route); ?>"><span class="gb-new-player-icon"><i class="fa-solid <?php echo $he($icon); ?>" aria-hidden="true"></i></span><span><strong><?php echo $he($newPlayerCopy[$key]); ?></strong><small><?php echo $he($newPlayerCopy[$key.'_sub']); ?></small></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        <?php endforeach; ?>
        <?php if($newPlayerSignedIn): ?>
        <a class="gb-new-player-logout" href="<?php echo $he(__BASE_URL__.'logout/'); ?>"><span class="gb-new-player-icon"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></span><span><strong><?php echo $he($newPlayerCopy['logout']); ?></strong><small><?php echo $he($newPlayerCopy['logout_sub']); ?></small></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        <?php endif; ?>
    </nav>
</article>

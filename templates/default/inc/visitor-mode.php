<?php
if(!defined('access'))exit;
$visitorEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
?>
<section class="visitor-mode" data-visitor-module="<?php echo $visitorEscape($visitorPage['key']); ?>" aria-labelledby="visitor-title">
    <header class="visitor-hero">
        <span class="visitor-emblem"><i class="fa-solid <?php echo $visitorEscape($visitorPage['icon']); ?>" aria-hidden="true"></i></span>
        <div><span class="visitor-badge">Visitor Mode</span><h1 id="visitor-title"><?php echo $visitorEscape($visitorPage['title']); ?></h1><p><?php echo $visitorEscape($visitorPage['intro']); ?></p></div>
    </header>
    <?php if($visitorBlocked): ?><p class="visitor-notice" role="alert">Please log in before performing this action. No changes have been made.</p><?php endif; ?>
    <div class="visitor-notice"><i class="fa-solid fa-lock" aria-hidden="true"></i><p>You are viewing a public introduction. Live account features, personal data and actions are available only after login. Availability depends on the server’s settings.</p></div>
    <div class="visitor-features">
        <?php foreach($visitorPage['features'] as $visitorFeature): ?>
            <article><h2><?php echo $visitorEscape($visitorFeature[0]); ?></h2><p><?php echo $visitorEscape($visitorFeature[1]); ?></p></article>
        <?php endforeach; ?>
    </div>
    <footer class="visitor-actions">
        <div><h2>Ready to participate?</h2><p>Log in to access your account, or create an account to get started.</p></div>
        <a class="btn btn-primary" href="<?php echo $visitorEscape(__BASE_URL__.'login/'); ?>"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Log in</a>
        <a class="btn btn-default" href="<?php echo $visitorEscape(__BASE_URL__.'register/'); ?>">Create account</a>
    </footer>
</section>
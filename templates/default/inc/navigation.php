<?php
require_once dirname(__DIR__, 3).'/includes/backend/src/PublicSite/Copy.php';
if(!defined('access'))exit;
$navLanguage=$_SESSION['language_display']??'en';
$navCopy=\WebEngine\Backend\PublicSite\Copy::get('navigation',$navLanguage);
$navPaletteCopy=\WebEngine\Backend\PublicSite\Copy::get('palettes',$navLanguage);
$navTickerCopy=\WebEngine\Backend\PublicSite\Copy::get('ticker-controls',$navLanguage);
$navWelcomeCopy=\WebEngine\Backend\PublicSite\Copy::get('welcome',$navLanguage);
$navEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
require_once dirname(__DIR__, 3).'/includes/backend/src/PublicSite/Languages.php';
$navLanguages=\WebEngine\Backend\PublicSite\Languages::installed(__PATH_LANGUAGES__);
$navGlow=\WebEngine\Backend\PublicSite\Presentation::instance()->navbarGlow();
?>
<nav id="muex-navbar" class="muex-navbar blue-navbar" data-nav-glow="<?php echo $navGlow['enabled']?'on':'off'; ?>" aria-label="<?php echo $navEscape($navCopy['menu']); ?>">
    <div class="muex-navbar-inner">
        <div class="muex-nav-links" id="muex-nav-links"><?php templateBuildNavbar(); ?></div>
        <div class="muex-extras" id="muexExtrasDrop">
                <button class="muex-extras-toggle muex-hamburger" type="button" id="muexExtrasToggle" aria-controls="muex-extras-menu" aria-expanded="false" aria-label="<?php echo $navEscape($navCopy['menu']); ?>"><i class="fa-solid fa-bars" aria-hidden="true"></i><span><?php echo $navEscape($navCopy['extras']); ?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
                <div class="muex-extras-menu" id="muex-extras-menu" inert>
                    <section class="muex-extras-section muex-extras-section-links" data-muex-extras-links><h3><i class="fa-solid fa-compass" aria-hidden="true"></i><?php echo $navEscape($navCopy['more']); ?></h3><ul id="muex-extras-links"><?php if(function_exists('templateBuildNavbarLinks')) { templateBuildNavbarLinks('extras'); } ?></ul></section>
                    <section class="muex-extras-section muex-extras-section-theme"><h3><i class="fa-solid fa-palette" aria-hidden="true"></i><?php echo $navEscape($preferenceCopy['color']); ?></h3><label class="mu-color-picker" for="mu-template-color"><i class="fa-solid fa-palette" aria-hidden="true"></i><span class="sr-only"><?php echo $navEscape($preferenceCopy['color']); ?></span><select id="mu-template-color" aria-label="<?php echo $navEscape($preferenceCopy['color']); ?>"><?php foreach($preferencePalettes as $palette): ?><option value="<?php echo $navEscape($palette['id']); ?>"<?php echo $palette['id']===($publicContentData['default_palette']??'blue')?' selected':''; ?>><?php echo $navEscape($navPaletteCopy[$palette['id']]??$palette['labels'][$navLanguage]??$palette['labels']['en']); ?></option><?php endforeach; ?></select></label></section>
                    <?php if(config('language_switch_active',true)): ?><section class="muex-extras-section muex-extras-section-language"><h3><i class="fa-solid fa-globe" aria-hidden="true"></i><?php echo $navEscape($navCopy['language']); ?></h3><div class="muex-lang-dropdown dropdown" id="muexLangDrop"><button class="muex-lang-toggle" type="button" aria-controls="muex-language-menu" aria-expanded="false" aria-label="<?php echo $navEscape($navCopy['language']); ?>"><i class="fa-solid fa-globe" aria-hidden="true"></i><span><?php echo strtoupper($navLanguage); ?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button><ul id="muex-language-menu" class="muex-lang-menu dropdown-menu dropdown-menu-right">
                    <?php foreach($navLanguages as $code=>$details): ?><li><a href="<?php echo __BASE_URL__.'language/switch/to/'.$code; ?>" <?php echo $code===$navLanguage?'aria-current="true"':''; ?>><?php if($details[1]!==''): ?><img src="<?php echo __PATH_TEMPLATE_IMG__.$details[1]; ?>" width="22" height="14" alt=""><?php endif; ?><?php echo $navEscape($details[0]); ?><?php if($code===$navLanguage): ?><i class="fa-solid fa-check" aria-hidden="true"></i><?php endif; ?></a></li><?php endforeach; ?>
                    </ul></div></section><?php endif; ?>
                    <section class="muex-extras-section muex-extras-section-ticker"><h3><i class="fa-solid fa-ranking-star" aria-hidden="true"></i><?php echo $navEscape($navTickerCopy['pause']); ?></h3><button class="mu-ticker-control" type="button" hidden data-ranking-ticker-toggle data-pause-label="<?php echo $navEscape($navTickerCopy['pause']); ?>" data-play-label="<?php echo $navEscape($navTickerCopy['play']); ?>" aria-label="<?php echo $navEscape($navTickerCopy['pause']); ?>" aria-controls="ranking-ticker" aria-pressed="false"><i class="fa-solid fa-pause" aria-hidden="true"></i></button></section>
                </div>
            </div>
        <div class="muex-nav-actions">
            <?php if(!isLoggedIn()): ?><a href="<?php echo __BASE_URL__; ?>register" class="muex-btn muex-btn-register mu-nav-register"><span><?php echo $navEscape($navCopy['register']); ?></span></a><a href="<?php echo __BASE_URL__; ?>login" class="muex-btn muex-btn-login"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i><span><?php echo $navEscape($navCopy['login']); ?></span></a>
            <?php else: ?><a href="<?php echo __BASE_URL__; ?>usercp/myaccount/" class="muex-btn muex-btn-login"><i class="fa-solid fa-user-gear" aria-hidden="true"></i><span>MyAccount</span></a><a href="<?php echo __BASE_URL__; ?>logout" class="muex-btn muex-btn-logout" aria-label="<?php echo $navEscape($navWelcomeCopy['logout']); ?>" title="<?php echo $navEscape($navWelcomeCopy['logout']); ?>"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></a><?php endif; ?>
        </div>
    </div>
</nav>

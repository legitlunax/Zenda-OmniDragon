<?php
if (!defined('access')) exit;
require_once dirname(__DIR__, 3).'/includes/classes/class.sitebranding.php';
require_once dirname(__DIR__, 3).'/includes/backend/src/PublicSite/Copy.php';
$siteLogo = SiteBranding::url('website_logo_url');
$siteLogoSize = \WebEngine\Backend\PublicSite\Presentation::instance()->logoDefaultSize();
$siteLogoSize = SiteBranding::logoSize($siteLogoSize);
if ($siteLogo === '') {
    $siteLogoFile = dirname(__DIR__).'/img/logo.png';
    $siteLogoSize = getimagesize($siteLogoFile) ?: $siteLogoSize;
    $siteLogo = __PATH_TEMPLATE_IMG__.'logo.png?v='.filemtime($siteLogoFile);
    // The bundled logo ships a WebP copy of the same artwork. It is the file the
    // browser downloads, so the hero image no longer costs 1.8 MB per visit.
    $siteLogoWebp = dirname(__DIR__).'/img/logo.webp';
    if (is_file($siteLogoWebp)) {
        $webpSize = getimagesize($siteLogoWebp);
        if (is_array($webpSize) && (int) $webpSize[0] > 0) {
            $siteLogoWebpUrl = __PATH_TEMPLATE_IMG__.'logo.webp?v='.filemtime($siteLogoWebp);
            $siteLogoWebpSize = $webpSize;
            // The hero shows the logo at 260 CSS pixels. The smaller copy is the
            // one the browser picks, the full copy stays available for that size.
            $siteLogoDisplay = dirname(__DIR__).'/img/logo-display.webp';
            if (is_file($siteLogoDisplay)) {
                $displaySize = getimagesize($siteLogoDisplay);
                if (is_array($displaySize) && (int) $displaySize[0] > 0) {
                    $siteLogoWebpUrl = __PATH_TEMPLATE_IMG__.'logo-display.webp?v='.filemtime($siteLogoDisplay).' '.$displaySize[0].'w, '.__PATH_TEMPLATE_IMG__.'logo.webp?v='.filemtime($siteLogoWebp).' '.$webpSize[0].'w';
                    $siteLogoWebpSize = $displaySize;
                    $siteLogoWebpSet = true;
                }
            }
        }
    }
}
$heroLocale = (string)($_SESSION['language_display'] ?? 'en');
$heroWelcomeCopy = \WebEngine\Backend\PublicSite\Copy::get('welcome', $heroLocale);
$heroSeason = SiteBranding::setting('server_info_season');
$heroExp = SiteBranding::setting('server_info_exp');
$heroDrop = SiteBranding::setting('server_info_drop');
$heroOnline = isset($online_players) ? max(0, (int)$online_players) : null;
$heroEsc = static function($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<header class="site-hero" aria-labelledby="site-hero-title">
    <div class="blue-shell site-hero-inner">
        <div class="site-hero-content">
            <p id="site-hero-title" class="site-hero-logo">
                <?php if (!empty($siteLogoWebpUrl)): ?><picture>
                    <source type="image/webp" srcset="<?php echo htmlspecialchars($siteLogoWebpUrl, ENT_QUOTES, 'UTF-8'); ?>" sizes="260px" width="<?php echo (int)$siteLogoWebpSize[0]; ?>" height="<?php echo (int)$siteLogoWebpSize[1]; ?>">
                <?php endif; ?>
                <img src="<?php echo htmlspecialchars($siteLogo, ENT_QUOTES, 'UTF-8'); ?>" width="<?php echo (int)$siteLogoSize[0]; ?>" height="<?php echo (int)$siteLogoSize[1]; ?>" alt="<?php echo SiteBranding::html(); ?>" decoding="async" fetchpriority="high">
                <?php if (!empty($siteLogoWebpUrl)): ?></picture><?php endif; ?>
            </p>
            <?php if ($heroSeason !== '' || $heroExp !== '' || $heroDrop !== '' || $heroOnline !== null): ?>
            <div class="game-hero-hud" role="group" aria-label="<?php echo SiteBranding::html(); ?>">
                <?php if ($heroSeason !== ''): ?><span class="game-hud-pill"><i class="fa-solid fa-crown" aria-hidden="true"></i><strong><?php echo $heroEsc($heroSeason); ?></strong></span><?php endif; ?>
                <?php if ($heroExp !== ''): ?><span class="game-hud-pill"><i class="fa-solid fa-bolt" aria-hidden="true"></i><span>EXP</span><strong><?php echo $heroEsc($heroExp); ?></strong></span><?php endif; ?>
                <?php if ($heroDrop !== ''): ?><span class="game-hud-pill"><i class="fa-solid fa-gem" aria-hidden="true"></i><span>DROP</span><strong><?php echo $heroEsc($heroDrop); ?></strong></span><?php endif; ?>
                <?php if ($heroOnline !== null): ?><span class="game-hud-pill game-hud-online"><span class="badge-dot" aria-hidden="true"></span><span><?php echo $heroEsc($heroWelcomeCopy['online'] ?? 'Online'); ?></span><strong><?php echo number_format($heroOnline); ?></strong></span><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php
require_once dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php';
require_once dirname(__DIR__, 4).'/includes/classes/class.sitebranding.php';
if(!defined('access') or !access) die();
if(!isset($publicContentData)) {
    if(function_exists('backend')) {
        $publicContentData = backend()->services()->get('public.content')->read((string)($_SESSION['language_display'] ?? 'en'), false);
    } else {
        $guildSettings = function_exists('loadConfig') ? loadConfig('guilds') : [];
        $guildsVisible = (new \WebEngine\Backend\Rankings\Visibility([], [], is_array($guildSettings) ? $guildSettings : []))->guildsShown();
        $footerLinks = [
            'explore' => [
                ['key' => 'levels', 'route' => 'rankings/levels/', 'external' => false],
            ],
            'account' => [
                ['key' => 'vip', 'route' => 'usercp/vipshop', 'external' => false],
            ],
        ];
        if($guildsVisible) {
            $footerLinks['explore'][] = ['key' => 'top-guilds', 'route' => 'rankings/top-guilds/', 'external' => false];
        }
        $publicContentData = [
            'discord' => '',
            'footer' => $footerLinks,
            'copy' => [
                'footer' => \WebEngine\Backend\PublicSite\Copy::get('footer', $_SESSION['language_display'] ?? 'en'),
            ],
        ];
    }
}
$discordLink = $publicContentData['discord'] ?? '';
$language = isset($_SESSION['language_display']) ? strtolower($_SESSION['language_display']) : 'en';
$t = $publicContentData['copy']['footer'] ?? \WebEngine\Backend\PublicSite\Copy::get('footer', $language);
$footerOptions = array_replace(['show_tagline'=>true,'show_discord'=>true], is_array($publicContentData['footer_options'] ?? null) ? $publicContentData['footer_options'] : []);
$footerGroups = array_filter($publicContentData['footer'] ?? [], static function($links) { return is_array($links) && count($links) > 0; });
?>

<div class="zf">
    <div class="zf-top">
        <section class="zf-brand"><a href="<?php echo __BASE_URL__; ?>"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span><strong><?php echo SiteBranding::html(); ?></strong></a><?php if ($footerOptions['show_tagline']): ?><p><?php echo htmlspecialchars($t['tag'],ENT_QUOTES,'UTF-8'); ?></p><?php endif; ?><?php if ($footerOptions['show_discord'] && \WebEngine\Backend\PublicSite\Content::url($discordLink) !== ''): ?><a class="zf-discord" href="<?php echo htmlspecialchars($discordLink,ENT_QUOTES,'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-discord" aria-hidden="true"></i><?php echo htmlspecialchars($t['discord'],ENT_QUOTES,'UTF-8'); ?></a><?php endif; ?></section>
        <?php $footerIcons=\WebEngine\Backend\PublicSite\Presentation::instance()->footerIcons(); foreach($footerGroups as $section=>$links): ?>
        <nav aria-label="<?php echo htmlspecialchars($t[$section]??$section,ENT_QUOTES,'UTF-8'); ?>"><h3><i class="fa-solid <?php echo htmlspecialchars($footerIcons[$section]??'fa-link',ENT_QUOTES,'UTF-8'); ?>" aria-hidden="true"></i><?php echo htmlspecialchars($t[$section]??$section,ENT_QUOTES,'UTF-8'); ?></h3><ul class="zf-links"><?php foreach($links as $link): ?><li><a href="<?php echo htmlspecialchars(($link['external']?'':__BASE_URL__).$link['route'],ENT_QUOTES,'UTF-8'); ?>"<?php echo $link['external']?' target="_blank" rel="noopener noreferrer"':''; ?>><?php echo htmlspecialchars($t[$link['key']]??$link['key'],ENT_QUOTES,'UTF-8'); ?></a></li><?php endforeach; ?></ul></nav>
        <?php endforeach; ?>
    </div>
    <div class="zf-bottom"><p>© <?php echo date('Y'); ?> <?php echo SiteBranding::html(); ?>. <?php echo htmlspecialchars($t['rights'],ENT_QUOTES,'UTF-8'); ?></p><p><?php echo htmlspecialchars($t['disclaimer'],ENT_QUOTES,'UTF-8'); ?></p></div>
</div>

<?php
declare(strict_types=1);
// Real views, synthetic configuration only. No CMS bootstrap, SQL, HTTP or providers.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';
require $root.'/includes/classes/class.sitebranding.php';
define('access', true);
define('__BASE_URL__', 'https://example.com/');
define('__PATH_TEMPLATE_IMG__', 'https://example.com/templates/default/img/');
define('__PATH_CLASSES__', $root.'/includes/classes/');
$settings = [];
function config($key, $return = false) { return $GLOBALS['settings'][$key] ?? null; }
function check_value($value) { return $value !== null && $value !== ''; }
function loadConfig($key) { return []; }
$checks = 0;
function brandingCheck($ok, $label) { if (!$ok) throw new RuntimeException($label); ++$GLOBALS['checks']; }
function brandingRender($file) {
    $publicContentData=['discord'=>SiteBranding::url('social_link_discord'),'copy'=>['footer'=>\WebEngine\Backend\PublicSite\Copy::get('footer',$_SESSION['language_display']??'en')],'footer'=>[]];
    ob_start(); try { include $GLOBALS['root'].'/'.$file; } finally { $html = ob_get_clean(); } return $html;
}
brandingCheck(SiteBranding::name() === 'MU Online', 'Neutral missing-name fallback');
brandingCheck(strpos(brandingRender('templates/default/inc/header.php'), '/img/logo.png?v=') !== false, 'Template logo is the default header image');
foreach (['', '  ', [], false] as $invalid) {
    $settings['server_name'] = $invalid;
    brandingCheck(SiteBranding::name() === 'MU Online', 'Neutral empty/invalid-name fallback');
}
$settings['server_name'] = 'Realm <script>alert(1)</script> & "Friends"';
brandingCheck(strpos(SiteBranding::html(), '<script>') === false, 'Custom names escape markup');
foreach (['javascript:alert(1)', 'data:image/svg+xml,test', '//example.com/logo.png', 'https://user:pass@example.com/logo.png', "https://example.com/\nlogo"] as $invalid) {
    $settings['website_logo_url'] = $invalid;
    brandingCheck(SiteBranding::url('website_logo_url') === '', 'Reject unsafe logo URL');
}
foreach (['en','es','pt'] as $language) {
    $_SESSION = ['language_display'=>$language];
    foreach (['templates/default/inc/header.php','templates/default/inc/modules/footer.php','modules/tos.php','modules/privacy.php','modules/rules.php','modules/refunds.php'] as $file) {
        $html = brandingRender($file);
        brandingCheck(stripos($html, 'zendamu') === false, 'No implicit original brand: '.$file);
        brandingCheck(strpos($html, '<script>alert(1)</script>') === false, 'Escaped configured identity: '.$file);
        brandingCheck(strpos($html, SiteBranding::html()) !== false, 'Configured identity rendered: '.$file);
        if (strpos($file,'footer.php') !== false) brandingCheck(strpos($html, 'href="https://discord') === false && strpos($html,'zf-discord"') === false, 'Unset Discord hidden');
    }
}
$settings = ['server_name'=>'ZendaMu', 'website_logo_url'=>'https://example.com/assets/logo.png', 'social_link_discord'=>'https://discord.gg/example'];
$html = brandingRender('templates/default/inc/header.php');
brandingCheck(strpos($html, 'alt="ZendaMu"') !== false && strpos($html, 'https://example.com/assets/logo.png') !== false, 'Explicit brand and logo remain supported');
brandingCheck(strpos(brandingRender('templates/default/inc/modules/footer.php'), 'https://discord.gg/example') !== false, 'Explicit Discord link rendered');
require $root.'/includes/backend/src/Rankings/Renderer.php';
function message($type, $text) {}
$renderer = new \WebEngine\Backend\Rankings\Renderer(['eyebrow'=>'Realm <script>alert(1)</script>', 'rankings'=>'Rankings', 'explore'=>'Explore'], __BASE_URL__);
ob_start(); $renderer->listing(['definitions'=>[]]); $rankingHtml=ob_get_clean();
brandingCheck(strpos($rankingHtml,'<script>')===false && strpos($rankingHtml,'&lt;script&gt;')!==false,'Configured ranking identity is escaped');
echo 'PASS: '.$checks." isolated commercial branding checks.\n";

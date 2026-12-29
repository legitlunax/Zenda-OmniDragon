<?php
/** All public stylesheet selection belongs to the active template. */
$cssBase=__PATH_TEMPLATE_CSS__;
$cssPage=(string)($_GET['page']??'news'); $cssSubpage=(string)($_GET['subpage']??'');
$cssRoute=in_array($cssPage,['usercp','profile'],true)&&$cssSubpage!==''?$cssPage.'-'.$cssSubpage:$cssPage;
$cssFiles=['vendor/google/fonts.css','vendor/fontawesome/css/all.min.css','vendor/bootstrap-3.4.1.css',
    'muex-theme.css','modules.css','global-blue.css','footer-blue.css','components/template.css','components/shared.css','navigation.css','navbar-extras.css'];
static $cachedCssComponents=null;
if($cachedCssComponents===null){
    $routesPath=dirname(__DIR__).'/css/components/routes.json';
    $cachedCssComponents=is_file($routesPath)?json_decode((string)file_get_contents($routesPath),true):[];
}
$cssComponents=$cachedCssComponents;
if(is_array($cssComponents)&&in_array($cssRoute,$cssComponents,true))$cssFiles[]='components/'.$cssRoute.'.css';
$cssModules=\WebEngine\Backend\PublicSite\Presentation::instance()->routeStylesheets();
$isVisitor = !function_exists('isLoggedIn') || !isLoggedIn();
if($isVisitor && in_array($cssRoute,['market','usercp-itemmarket','usercp-workshop','usercp-vipshop','usercp-voteshop','usercp-guilds','lottery','usercp-lottery','usercp-supporttickets','battlepass'],true))$cssFiles[]='visitor-mode.css';
foreach($cssModules[$cssRoute]??[] as $cssFile)$cssFiles[]=$cssFile;
if($cssPage==='character-market')$cssFiles[]='character-exchange.css';
if(in_array($cssPage,['rankings','newrankings'],true)&&$cssSubpage==='hall-of-honor')$cssFiles[]='components/hall-of-honor.css';
if(in_array($cssPage,['rankings','newrankings'],true)&&$cssSubpage==='hall-of-fame')$cssFiles[]='components/hall-of-fame.css';
if($cssPage==='castlesiege'||(in_array($cssPage,['rankings','newrankings'],true)&&$cssSubpage==='castlesiege'))$cssFiles[]='components/castlesiege.css';
if($cssRoute==='usercp-guilds')$cssFiles[]='components/castlesiege.css';
$cssFiles[]='ranking-ticker.css';
$cssFiles[]='preferences.css';
$cssFiles[]='site-experience.css';
$cssFiles[]='masthead.css';
$cssFiles[]='components/localization.css';
if($cssPage==='news' && !empty($isHomepage)){
    $cssFiles[]='components/home-events.css';
    $cssFiles[]='components/home-new-players.css';
    $cssFiles[]='components/home-news.css';
    $cssFiles[]='components/home-rankings.css';
    $cssFiles[]='components/home-systems.css';
}
// Game template visual layer precedes the shared frames; palette tokens remain in the existing palette link.
$cssFiles[]='game-theme.css';
$cssFiles[]='server-switcher.css';
$cssFiles[]='components/containers.css';
static $cachedAssetMtimes=[];
$assetMtime=static function(string $path)use(&$cachedAssetMtimes):int{
    return $cachedAssetMtimes[$path] ?? ($cachedAssetMtimes[$path]=(int)@filemtime($path));
};
foreach($cssFiles as $cssFile) {
    $cssPath=dirname(__DIR__).'/css/'.$cssFile;
    if(!is_file($cssPath))continue;
    echo '<link rel="stylesheet" href="'.htmlspecialchars($cssBase.$cssFile.'?v='.$assetMtime($cssPath),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
}
// Only the color scheme the page shows is loaded. The visitor may pick another
// one, and preferences.js then loads that scheme on demand.
$paletteId = (string)($publicContentData['default_palette'] ?? 'blue');
if (!preg_match('/^[a-z][a-z0-9_-]*$/D', $paletteId)) $paletteId = 'blue';
$paletteFile = 'palettes/'.$paletteId.'.css';
if (!is_file(dirname(__DIR__).'/css/'.$paletteFile)) $paletteFile = 'palettes.css';
$palettePath = dirname(__DIR__).'/css/'.$paletteFile;
echo '<link rel="stylesheet" id="mu-palette-stylesheet" href="'.htmlspecialchars($cssBase.$paletteFile.'?v='.$assetMtime($palettePath),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'style-data.js?v='.$assetMtime(dirname(__DIR__).'/js/style-data.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'ranking-ticker.js?v='.$assetMtime(dirname(__DIR__).'/js/ranking-ticker.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'site-experience.js?v='.$assetMtime(dirname(__DIR__).'/js/site-experience.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'navigation.js?v='.$assetMtime(dirname(__DIR__).'/js/navigation.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'navbar-overflow.js?v='.$assetMtime(dirname(__DIR__).'/js/navbar-overflow.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'navbar-scroll.js?v='.$assetMtime(dirname(__DIR__).'/js/navbar-scroll.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if(in_array($cssPage,['rankings','newrankings'],true))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'rankings-navigation.js?v='.$assetMtime(dirname(__DIR__).'/js/rankings-navigation.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssPage==='castlesiege'||(in_array($cssPage,['rankings','newrankings'],true)&&$cssSubpage==='castlesiege'))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'castlesiege.js?v='.$assetMtime(dirname(__DIR__).'/js/castlesiege.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
$cssPalettes = is_array($preferencePalettes ?? null) ? $preferencePalettes : (class_exists(\WebEngine\Backend\PublicSite\Palettes::class) ? \WebEngine\Backend\PublicSite\Palettes::all() : []);
echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'preferences.js?v='.$assetMtime(dirname(__DIR__).'/js/preferences.js'),ENT_QUOTES,'UTF-8').'" data-colors="'.htmlspecialchars(json_encode(is_array($cssPalettes) ? array_column($cssPalettes,'id') : []),ENT_QUOTES,'UTF-8').'" data-scope="'.htmlspecialchars((string)parse_url(__BASE_URL__,PHP_URL_PATH),ENT_QUOTES,'UTF-8').'" data-palette-base="'.htmlspecialchars($cssBase.'palettes/',ENT_QUOTES,'UTF-8').'" data-palette-version="'.htmlspecialchars((string)$assetMtime(dirname(__DIR__).'/css/palettes.css'),ENT_QUOTES,'UTF-8').'"></script>'.PHP_EOL;
if(in_array($cssPage,['events','news','info'],true))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'event-calendar.js?v='.$assetMtime(dirname(__DIR__).'/js/event-calendar.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
// The homepage account card signs in through the login route, so it refreshes
// its CSRF token the same way the standalone login page does.
if($cssPage==='news' && !empty($isHomepage))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'auth-session.js?v='.$assetMtime(dirname(__DIR__).'/js/auth-session.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssPage==='news' && !empty($isHomepage))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'home-rankings.js?v='.$assetMtime(dirname(__DIR__).'/js/home-rankings.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if(in_array($cssRoute,['usercp-vipshop','usercp-voteshop'],true))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'commerce.js?v='.$assetMtime(dirname(__DIR__).'/js/commerce.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssRoute==='usercp-voteshop')echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'social-shares.js?v='.$assetMtime(dirname(__DIR__).'/js/social-shares.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssRoute==='usercp-voteshop')echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'vote-exchange-tabs.js?v='.$assetMtime(dirname(__DIR__).'/js/vote-exchange-tabs.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssRoute==='usercp-guilds')echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'guilds.js?v='.$assetMtime(dirname(__DIR__).'/js/guilds.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssRoute==='usercp-myaccount')echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'characterpanel.js?v='.$assetMtime(dirname(__DIR__).'/js/characterpanel.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssRoute==='usercp-supporttickets')echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'supporttickets.js?v='.$assetMtime(dirname(__DIR__).'/js/supporttickets.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if($cssPage==='battlepass'&&!$isVisitor)echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'battlepass.js?v='.$assetMtime(dirname(__DIR__).'/js/battlepass.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if(in_array($cssRoute,['usercp-itemmarket','market','usercp-warehouse','warehouse','usercp-webshop','webshop'],true))echo '<script src="'.htmlspecialchars(__PATH_TEMPLATE_JS__.'item-market.js?v='.(is_file(dirname(__DIR__).'/js/item-market.js')?$assetMtime(dirname(__DIR__).'/js/item-market.js'):1),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;

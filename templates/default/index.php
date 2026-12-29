<?php
require_once dirname(__DIR__, 2).'/includes/backend/src/PublicSite/Copy.php';

if(!defined('access') or !access) die();
if (is_numeric($_GET['page'] ?? null) && isset($_SERVER['REQUEST_URI'])) {
    $uriPath = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $basePath = defined('__BASE_URL__') ? trim((string)parse_url(__BASE_URL__, PHP_URL_PATH), '/') : '';
    if ($basePath !== '' && strpos($uriPath, $basePath) === 0) {
        $uriPath = trim(substr($uriPath, strlen($basePath)), '/');
    }
    $segments = array_values(array_filter(explode('/', $uriPath), 'strlen'));
    if (!empty($segments[0])) {
        $recPage = preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[0]);
        $recSubpage = isset($segments[1]) ? preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[1]) : '';
        if ($recPage !== '' && !is_numeric($recPage)) {
            if (!isset($_GET['catalog_page'])) {
                $_GET['catalog_page'] = $_GET['page'];
            }
            $_GET['page'] = $recPage;
            $_REQUEST['page'] = $recPage;
            if ($recSubpage !== '') {
                $_GET['subpage'] = $recSubpage;
                $_REQUEST['subpage'] = $recSubpage;
            }
        }
    }
}
include('inc/template.functions.php');
include __DIR__.'/inc/site-copy.php';

# Pages that use full width (no sidebar)
$fullWidthPages = \WebEngine\Backend\PublicSite\Presentation::instance()->fullWidthPages();

# Prepared by the public controller before rendering this shell.
$online_players = $publicShellData['online_players'] ?? 0;
$isHomepage = ($publicShellData['is_homepage'] ?? false) && empty($_REQUEST['page']);
$preferenceLanguage = $_SESSION['language_display'] ?? 'en';
$preferenceLabels = \WebEngine\Backend\PublicSite\Copy::all('preferences');
$preferenceCopy = $preferenceLabels[$preferenceLanguage] ?? $preferenceLabels['en'];
$seoRequest=$_GET;
if($isHomepage)$seoRequest=['page'=>''];
$seo=\WebEngine\Backend\PublicSite\Seo::build(webengineConfigs(),$seoRequest,(string)$preferenceLanguage,__BASE_URL__,(array)loadCache('news.cache'));
$preferencePalettes=$publicContentData['palettes'] ?? (class_exists(\WebEngine\Backend\PublicSite\Palettes::class) ? \WebEngine\Backend\PublicSite\Palettes::all() : []);
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($seo['html_language']??$seo['language'],ENT_QUOTES,'UTF-8'); ?>" data-theme-color="<?php echo htmlspecialchars($publicContentData['default_palette']??'blue',ENT_QUOTES,'UTF-8'); ?>" data-template="game">
	<head>
		<meta charset="utf-8"/>
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php echo \WebEngine\Backend\PublicSite\Seo::head($seo); ?>
		<meta name="generator" content="WebEngine <?php echo __WEBENGINE_VERSION__; ?>"/>
		<meta name="author" content="Lautaro Angelico"/>
		<?php require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php'; if (SiteBranding::asset('favicon') !== ''): ?>
		<link rel="icon" type="image/png" href="<?php echo htmlspecialchars(SiteBranding::asset('favicon'), ENT_QUOTES, 'UTF-8'); ?>"/>
		<link rel="apple-touch-icon" href="<?php echo htmlspecialchars(SiteBranding::asset('favicon'), ENT_QUOTES, 'UTF-8'); ?>"/>
		<?php else: ?>
		<link rel="icon" type="image/x-icon" href="<?php echo __PATH_TEMPLATE__; ?>favicon.ico?v=<?php echo filemtime(__DIR__.'/favicon.ico'); ?>"/>
		<link rel="icon" type="image/svg+xml" sizes="any" href="<?php echo __PATH_TEMPLATE__; ?>favicon.svg?v=<?php echo filemtime(__DIR__.'/favicon.svg'); ?>"/>
		<link rel="apple-touch-icon" sizes="256x256" href="<?php echo __PATH_TEMPLATE__; ?>favicon.png?v=<?php echo filemtime(__DIR__.'/favicon.png'); ?>"/>
		<?php endif; ?>

		<?php include __DIR__.'/inc/stylesheets.php'; ?>
		<?php echo SiteBranding::style(); ?>
		<script>var baseUrl = <?php echo json_encode(__BASE_URL__,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script>
	</head>
	<body class="muex-body game-template-body<?php echo ($_GET['page']??'')==='usercp'&&($_GET['subpage']??'')==='myaccount'?' myaccounts-view':''; ?>" data-signed-in-account="<?php echo isLoggedIn() ? htmlspecialchars((string)$_SESSION['username'],ENT_QUOTES,'UTF-8') : ''; ?>">
		<a class="mu-skip-link" href="#content"><?php echo $siteEscape($siteCopy['skip']); ?></a>
		<?php include __DIR__.'/inc/ranking-ticker.php'; ?>

		<?php include __DIR__.'/inc/header.php'; ?>

		<?php include __DIR__.'/inc/navigation.php'; ?>

		<!-- ========== MAIN CONTENT AREA ========== -->
		<div id="container">
			<main id="content" tabindex="-1">
				<div class="muex-body-wrap">
					<?php if($isHomepage) { ?>
						<?php include(__PATH_TEMPLATE_ROOT__ . 'inc/modules/home.php'); ?>
					<?php } elseif(in_array($_REQUEST['page']??'', $fullWidthPages,true)) { ?>

						<!-- Full Width (e.g. Rankings) -->
						<div class="muex-grid no-sidebar">
							<div class="muex-main">
								<?php $handler->loadModule($_REQUEST['page'] ?? null,$_REQUEST['subpage'] ?? null); ?>
							</div>
						</div>

					<?php } else { ?>

						<!-- Main Content: the retired right sidebar left an empty column behind -->
						<div class="muex-grid no-sidebar">

							<!-- Main Content -->
							<div class="muex-main">
									<?php $handler->loadModule($_REQUEST['page'] ?? null,$_REQUEST['subpage'] ?? null); ?>

								<!-- Castle Siege Banner -->
								<div class="muex-cs-row">
									<?php templateDisplayCSBanner(); ?>
								</div>
							</div>
						</div>

					<?php } ?>
				</div>
			</main>
		</div>

		<!-- ========== FOOTER ========== -->
		<footer class="footer">
			<?php include(__PATH_TEMPLATE_ROOT__ . 'inc/modules/footer.php'); ?>
		</footer>

		<!-- Back to Top -->
		<button class="back-to-top" id="backToTop" type="button" hidden aria-label="<?php echo $siteEscape($siteCopy['top']); ?>">
			<i class="fa-solid fa-chevron-up" aria-hidden="true"></i>
		</button>

		<!-- The community embed loads only when requested. -->
		<?php if(!empty($publicContentData['chat']['enabled'])): ?><div class="mu-community-chat" data-community-chat data-chat-server="<?php echo $siteEscape($publicContentData['chat']['server'] ?? ''); ?>" data-chat-channel="<?php echo $siteEscape($publicContentData['chat']['channel'] ?? ''); ?>">
			<button type="button" hidden data-chat-launch data-loading-label="<?php echo $siteEscape($siteCopy['loading']); ?>" data-error-label="<?php echo $siteEscape($siteCopy['retry']); ?>"><i class="fa-brands fa-discord" aria-hidden="true"></i><span><?php echo $siteEscape($siteCopy['chat']); ?></span></button>
			<p data-chat-status role="status"></p>			
		</div>

		<?php endif; ?>
		<!-- JavaScript -->
		<script src="<?php echo __PATH_TEMPLATE_JS__; ?>vendor/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="></script>
		<script src="<?php echo __PATH_TEMPLATE_JS__; ?>vendor/bootstrap-3.4.1.min.js" integrity="sha384-aJ21OjlMXNL5UyIl/XNwTMqvzeRMZH2w8c5cRVpzpU8Y5bApTppSuUkhZXN0VxHd"></script>
		<script src="<?php echo __PATH_TEMPLATE_JS__; ?>main.js?v=<?php echo filemtime(__DIR__.'/js/main.js'); ?>"></script>
        <?php if(in_array($_GET['page']??'', ['character','character-market'],true)||($_GET['page']??'')==='profile'&&($_GET['subpage']??'')==='player'): ?>
        <script src="<?php echo __PATH_TEMPLATE_JS__; ?>commerce-images.js?v=<?php echo filemtime(__DIR__.'/js/commerce-images.js'); ?>"></script>
        <script src="<?php echo __PATH_TEMPLATE_JS__; ?>item-market.js?v=<?php echo filemtime(__DIR__.'/js/item-market.js'); ?>"></script>
        <script src="<?php echo __PATH_TEMPLATE_JS__; ?>character-exchange.js?v=<?php echo filemtime(__DIR__.'/js/character-exchange.js'); ?>"></script>
        <?php endif; ?>
	</body>
</html>

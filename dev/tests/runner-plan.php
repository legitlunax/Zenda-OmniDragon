<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/run.php';

$checks = 0;
function runnerCheck(bool $ok, string $label): void {
    global $checks;
    if(!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function runnerNames(array $plan): array {
    return array_column($plan, 'name');
}
$root = dirname(__DIR__, 2);
$offline = webengineRegressionPlan(['--offline'], $root);
$names = runnerNames($offline);
$workspaceFixtures = ['admin-cache-bootstrap.php', 'cache-manager.php', 'php-compatibility.php', 'sdk-commerce-independent.php', 'sdk-surface-compatibility.php', 'commerce-contract-preparation.php', 'sdk-commerce-setup.php', 'commerce-setup-retired.php', 'commerce-form-guard.php', 'player-profile-page.php', 'autoconfigure-unsafe-mode.php', 'server-mode-admin.php', 'commerce-mode-ui.php', 'storage-reader-agreement.php', 'storage-geometry-authority.php', 'warehouse-main-warehouse-page.php', 'warehouse-module-links.php', 'omniversal-editor-writes.php', 'e2e/run-e2e.php', 'unsafe-mode-serial-allocator.php', 'commerce-readiness.php', 'commerce-component-readiness.php', 'evidence-cache-ownership.php', 'ai-project-index.php', 'commerce-deployment-candidate.php', 'currency-vocabulary-unification.php', 'character-class-vocabulary.php', 'public-origin.php', 'material-palette.php', 'template-frames.php'];
runnerCheck(array_slice($names, -count($workspaceFixtures)) === $workspaceFixtures, 'Reviewed workspace, cache, SDK compatibility and administration fixtures enter the offline release gate');
$names = array_slice($names, 0, -count($workspaceFixtures));
$baseline = ['backend.php', 'account-dashboard.php', 'commerce.php', 'character-services.php', 'admin-security.php', 'events.php', 'password-codec.php', 'character-server-adapters.php'];
foreach($baseline as $name) runnerCheck(in_array($name, $names, true), 'Offline retains reviewed baseline '.$name);
runnerCheck(in_array('runner-plan.php', $names, true), 'Runner safety itself remains in the offline plan');
runnerCheck($names === array_merge($baseline, ['account-read-repositories.php', 'runner-plan.php', 'diagnostic-logger.php', 'database-diagnostics.php', 'database-operation-context.php', 'database-transaction-failures.php', 'error-handler.php', 'legacy-api-diagnostics.php', 'diagnostic-boundaries.php', 'entry-diagnostics.php', 'home-guilds.php', 'newrankings-cache.php', 'ranking-ticker.php', 'ranking-ticker-render.php', 'public-site-read.php', 'overview-downloads-ui.php', 'home-events-read.php', 'ranking-rendering.php', 'account-workflows.php', 'account-workflow-controllers.php', 'account-workflow-repositories.php', 'account-workflow-composition.php', 'character-picker.php', 'legacy-character-s21.php', 'character-wallet-repository.php', 'lottery.php', 'lottery-ui.php', 'game-profile-support.php', 'kayito-support.php', 'universal-database-core.php', 'webshop-multiwarehouse.php', 'workshop-page.php', 'admin-workspace.php', 'gift-redemption-request.php', 'social-sharing.php', 'discord-link-web.php', 'vote-exchange-tabs.php', 'admin-vipshop-workspace.php', 'commerce-page-errors.php', 'market-page-request.php', 'commerce-approvals.php', 'stripe.php', 'content-identity-portability.php', 'admin-battlepass-tools.php', 'news-cover.php', 'news-article-images.php', 'backend-api-commerce.php']), 'Only explicitly reviewed additions enter the offline allowlist');
$names = runnerNames($offline);
runnerCheck(count($names) === count(array_unique($names)), 'No selected check runs twice');
foreach($offline as $check) {
    runnerCheck($check['command'] === [PHP_BINARY, $root.'/dev/tests/'.$check['name']], 'Offline invokes only explicit PHP test paths without extra modes');
    runnerCheck($check['family'] === 'reviewed PHP fixture', 'Offline check has a reviewed fixture classification');
}
runnerCheck($offline === webengineRegressionPlan(['--offline', '--unit-only'], $root), 'Offline takes precedence over the legacy unit-only option');
foreach(['backend configuration', 'guilds.php', 'sessions.php', 'xsolla-http.php', 'stylesheets.php', 'character-panel-sql.php', 'seo-http.php', 'public-site-http.php', 'kayito-sql-integration.php'] as $name) {
    runnerCheck(!in_array($name, $names, true), 'Offline excludes installed/SQL/HTTP/unreviewed check '.$name);
}
$withNode = webengineRegressionPlan(['--offline', '--node'], $root);
$js = array_slice($withNode, count($offline));
runnerCheck(count($js) === 22, 'Node adds twenty-two reviewed available isolated suites');
$expectedJs = ['guilds-ui.js','guilds-performance-ui.js','frontend-performance-ui.js','supporttickets-ui.js','characterpanel-ui.js','event-calendar-ui.js','home-events-ui.js','site-experience-ui.js','social-sharing-ui.js','vote-exchange-tabs-ui.js','admin-config-ui.js','ranking-ticker-motion.js','item-market-ui.js','webshop-checkout-ui.js','workshop-ui.js','recipe-builder.js','catalog-gallery.js','catalog-editor.js','commerce-images.js'];
$expectedJs = array_merge($expectedJs, ['native-recovery-ui.js', 'architecture-audit-ui.js', 'battlepass-claimed-ui.js']);
runnerCheck(runnerNames($js) === $expectedJs, 'Only the reviewed JavaScript allowlist is dispatched');
foreach($js as $check) runnerCheck($check['family'] === 'isolated JS fixture' && $check['command'] === ['node', $root.'/dev/tests/'.$check['name']], 'Node invokes only fixture files without browser or server modes');
foreach(['commerce-browser.js', 'navigation-browser.js', 'admin-module-workspace-ui.js', 'server-mode-ui.js', 'admin-vipshop-orders.js', 'sidebar-performance-ui.js'] as $name) {
    runnerCheck(!in_array($name, runnerNames($js), true), 'Browser/manual or unreviewed JS stays excluded '.$name);
}

// Legacy compatibility checks inspect plans only, never installed configuration or live HTTP.
$legacy = webengineRegressionPlan(['--unit-only'], $root);
$expectedLegacy = ['backend.php','seo.php','admin-players.php','admin-player-directory.php','admin-player-moderation.php','admin-player-hub.php','admin-player-currency.php','admin-player-storage.php','omniversal-player-visual.php','omniversal-mechanisms.php','universal-warehouse-container.php','admin-commerce-family.php','character-panel.php','events.php','events-state.php','guilds.php','guilds-language.php','guilds-website-settings.php','mercadopago-webhook.php','supporttickets-redirects.php','support-interface.php','vipshop-tebex.php','paypal.php','home-guilds.php','newrankings-cache.php','automatic-tasks.php','automatic-task-integration.php','scheduler-tasks.php','sessions.php','hall-of-honor.php','commerce.php','vip-perks.php','social-sharing.php','discord-link.php','discord-link-web.php','vote-exchange-tabs.php','character-picker.php','character-services.php','account-dashboard.php','admin-security.php','admin-config-ux.php','admin-legacy-actions.php','admin-news-content.php','admin-extra-config.php','admin-commerce-config.php','admin-navigation.php','backend configuration'];
runnerCheck(runnerNames($legacy) === $expectedLegacy, 'Legacy unit-only selection and order remain unchanged');
$default = webengineRegressionPlan([], $root);
runnerCheck(count($default) === count($legacy)+9, 'Default still adds nine HTTP suites');
$expectedHttp = ['seo-http.php','backend-http.php','payments-http.php','stylesheets.php','home-http.php','hall-of-honor-http.php','account-dashboard-http.php','admin-security-http.php','site-experience-http.php'];
runnerCheck(runnerNames($default) === array_merge(array_slice($expectedLegacy, 0, -1), $expectedHttp, ['backend configuration']), 'The default preserves the exact original HTTP selection and order');
runnerCheck(end($default)['command'] === [PHP_BINARY, $root.'/dev/tools/backend.php', 'validate'], 'Legacy installed configuration validation remains last');
$expectedLegacyJs = ['guilds-ui.js','guilds-performance-ui.js','frontend-performance-ui.js','sidebar-performance-ui.js','supporttickets-ui.js','characterpanel-ui.js','event-calendar-ui.js','home-events-ui.js','site-experience-ui.js','social-sharing-ui.js','vote-exchange-tabs-ui.js','admin-config-ui.js'];
runnerCheck(runnerNames(webengineRegressionPlan(['--unit-only', '--node'], $root)) === array_merge($expectedLegacy, $expectedLegacyJs), 'Legacy Node execution also preserves its original selection and order');

$dispatched = [];
$executor = static function(array $command, string $name) use(&$dispatched): int { $dispatched[] = [$command, $name]; return 0; };
foreach([['--list'], ['--offline', '--node', '--list'], ['--help']] as $options) {
    ob_start(); $status = webengineRegressionMain($options, $executor); $output = ob_get_clean();
    runnerCheck($status === 0 && $output !== '' && $dispatched === [], 'Listing/help never invokes a process');
}
ob_start(); $status = webengineRegressionMain(['--offline'], $executor); $output = ob_get_clean();
runnerCheck($status === 0 && array_column($dispatched, 1) === $names, 'Offline execution dispatches exactly the approved plan through the process boundary');
runnerCheck(strpos($output, 'All selected checks passed.') !== false, 'Successful dispatch reports completion');
$attempts = 0;
$failures = [];
$reportFailure = static function(string $message) use(&$failures): void { $failures[] = $message; };
ob_start(); $status = webengineRegressionMain(['--offline'], static function() use(&$attempts): int { ++$attempts; return 17; }, $reportFailure); $output = ob_get_clean();
runnerCheck($status === 1 && $attempts === 1, 'A failed check stops subsequent dispatch and returns failure');
runnerCheck(strpos($output, 'All selected checks passed.') === false, 'Failure never prints successful completion');
runnerCheck($failures === ['backend.php failed with exit code 17'], 'Failure identifies the selected check and process exit code');
$attempts = 0; $failures = [];
ob_start(); $status = webengineRegressionMain(['--offline'], static function() use(&$attempts): int { ++$attempts; throw new RuntimeException('Synthetic process unavailable'); }, $reportFailure); ob_end_clean();
runnerCheck($status === 1 && $attempts === 1 && $failures === ['Synthetic process unavailable'], 'A process launch failure also stops subsequent dispatch');
$dispatched = []; $failures = [];
$status = webengineRegressionMain(['--offline', '--sql'], $executor, $reportFailure);
runnerCheck($status === 1 && $dispatched === [] && count($failures) === 1, 'Unsupported integration flags fail before any process is started');
echo 'PASS: '.$checks.' runner safety checks. Plans and injected process stubs only; no SQL, HTTP or provider access.'.PHP_EOL;

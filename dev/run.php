<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Explicit plans keep new tests out of offline execution until their isolation is reviewed. */
function webengineRegressionPlan(array $options, string $root): array {
    $offline = in_array('--offline', $options, true);
    $tests = $offline
        ? ['backend.php', 'account-dashboard.php', 'commerce.php', 'character-services.php', 'admin-security.php', 'events.php', 'password-codec.php', 'character-server-adapters.php', 'account-read-repositories.php', 'runner-plan.php',
            'diagnostic-logger.php', 'database-diagnostics.php', 'database-operation-context.php', 'database-transaction-failures.php', 'error-handler.php', 'legacy-api-diagnostics.php', 'diagnostic-boundaries.php', 'entry-diagnostics.php',
            'home-guilds.php', 'newrankings-cache.php', 'ranking-ticker.php', 'ranking-ticker-render.php', 'public-site-read.php', 'overview-downloads-ui.php', 'home-events-read.php', 'ranking-rendering.php',
            'account-workflows.php', 'account-workflow-controllers.php', 'account-workflow-repositories.php', 'account-workflow-composition.php',
            'character-picker.php', 'legacy-character-s21.php', 'character-wallet-repository.php', 'lottery.php', 'lottery-ui.php', 'game-profile-support.php', 'kayito-support.php', 'universal-database-core.php', 'webshop-multiwarehouse.php', 'workshop-page.php', 'admin-workspace.php', 'gift-redemption-request.php',
        'social-sharing.php', 'discord-link-web.php', 'vote-exchange-tabs.php', 'admin-vipshop-workspace.php', 'commerce-page-errors.php', 'market-page-request.php', 'commerce-approvals.php', 'stripe.php', 'content-identity-portability.php', 'admin-battlepass-tools.php', 'news-cover.php', 'news-article-images.php']
        : ['backend.php','seo.php','admin-players.php','admin-player-directory.php','admin-player-moderation.php','admin-player-hub.php','admin-player-currency.php','admin-player-storage.php','omniversal-player-visual.php','omniversal-mechanisms.php','universal-warehouse-container.php','admin-commerce-family.php','character-panel.php','events.php','events-state.php','guilds.php','guilds-language.php','guilds-website-settings.php',
            'mercadopago-webhook.php','supporttickets-redirects.php','support-interface.php','vipshop-tebex.php','paypal.php','home-guilds.php','newrankings-cache.php','automatic-tasks.php','automatic-task-integration.php','scheduler-tasks.php','sessions.php','hall-of-honor.php','commerce.php','vip-perks.php','social-sharing.php','discord-link.php','discord-link-web.php','vote-exchange-tabs.php','character-picker.php','character-services.php','account-dashboard.php','admin-security.php','admin-config-ux.php','admin-legacy-actions.php','admin-news-content.php','admin-extra-config.php','admin-commerce-config.php','admin-navigation.php'];
    if($offline) {
        $tests[]='backend-api-commerce.php';
        // Reviewed isolation: synthetic sessions/temporary directories and in-memory SQLite only.
        // The SDK compatibility gates refuse the legacy Commerce Core autoload, so a legacy
        // dependency in a player surface is a failure here rather than a silent fallback.
        $tests = array_merge($tests, ['admin-cache-bootstrap.php', 'cache-manager.php', 'php-compatibility.php',
            'sdk-commerce-independent.php', 'sdk-surface-compatibility.php', 'commerce-contract-preparation.php',
            'sdk-commerce-setup.php', 'commerce-setup-retired.php', 'commerce-form-guard.php', 'player-profile-page.php', 'autoconfigure-unsafe-mode.php', 'server-mode-admin.php', 'commerce-mode-ui.php', 'storage-reader-agreement.php', 'storage-geometry-authority.php', 'warehouse-main-warehouse-page.php', 'warehouse-module-links.php', 'omniversal-editor-writes.php', 'e2e/run-e2e.php', 'unsafe-mode-serial-allocator.php', 'commerce-readiness.php', 'commerce-component-readiness.php', 'evidence-cache-ownership.php', 'ai-project-index.php', 'commerce-deployment-candidate.php', 'currency-vocabulary-unification.php', 'character-class-vocabulary.php', 'public-origin.php', 'material-palette.php', 'template-frames.php']);
    }
    if(!$offline && !in_array('--unit-only', $options, true)) {
        $tests = array_merge($tests, ['seo-http.php','backend-http.php','payments-http.php','stylesheets.php','home-http.php','hall-of-honor-http.php','account-dashboard-http.php','admin-security-http.php','site-experience-http.php']);
    }
    $plan = [];
    foreach($tests as $test) {
        $plan[] = ['name'=>$test, 'family'=>$offline ? 'reviewed PHP fixture' : 'legacy PHP selection', 'command'=>[PHP_BINARY, $root.'/dev/tests/'.$test]];
    }
    if(!$offline) {
        $plan[] = ['name'=>'backend configuration', 'family'=>'installed configuration validation', 'command'=>[PHP_BINARY, $root.'/dev/tools/backend.php', 'validate']];
    }
    if(in_array('--node', $options, true)) {
        // These suites read production sources into vm contexts with fake DOM/transport/timers.
        $nodeTests = ['guilds-ui.js','guilds-performance-ui.js','frontend-performance-ui.js','sidebar-performance-ui.js','supporttickets-ui.js','characterpanel-ui.js','event-calendar-ui.js','home-events-ui.js','site-experience-ui.js','social-sharing-ui.js','vote-exchange-tabs-ui.js','admin-config-ui.js'];
        if($offline) {
            $nodeTests[] = 'ranking-ticker-motion.js';
            $nodeTests[] = 'item-market-ui.js';
            $nodeTests[] = 'webshop-checkout-ui.js';
            $nodeTests[] = 'workshop-ui.js';
            $nodeTests[] = 'recipe-builder.js';
            $nodeTests[] = 'catalog-gallery.js';
            $nodeTests[] = 'catalog-editor.js';
            $nodeTests[] = 'commerce-images.js';
            $nodeTests[] = 'native-recovery-ui.js';
            $nodeTests[] = 'architecture-audit-ui.js';
            $nodeTests[] = 'battlepass-claimed-ui.js';
        }
        foreach($nodeTests as $test) {
            // The retired default sidebar source is absent; preserve this historical check only in the legacy plan.
            if($offline && $test === 'sidebar-performance-ui.js') continue;
            $plan[] = ['name'=>$test, 'family'=>'isolated JS fixture', 'command'=>['node', $root.'/dev/tests/'.$test]];
        }
    }
    return $plan;
}

/** The injected process executor lets the safety fixture exercise dispatch without subprocesses. */
function webengineRegressionMain(array $options, ?callable $execute = null, ?callable $reportFailure = null): int {
    $reportFailure = $reportFailure ?? static function(string $message): void { fwrite(STDERR, $message.PHP_EOL); };
    if(in_array('--help', $options, true)) {
        echo "Usage: php dev/run.php [--offline | --unit-only] [--node] [--list]\n";
        echo "--offline  Run only reviewed isolated fixtures; no installed configuration validation, HTTP or MSSQL.\n";
        echo "--unit-only  Preserve the legacy selection without live HTTP suites; still validates installed configuration.\n";
        echo "--node  Also run the reviewed Node DOM/vm interaction fixtures (Node must be on PATH).\n";
        echo "--list  Print the selected checks without starting any process.\n";
        echo "Default execution retains the legacy regression and installed configuration checks.\n";
        return 0;
    }
    foreach($options as $option) {
        if(!in_array($option, ['--offline', '--unit-only', '--node', '--list'], true)) {
            $reportFailure('Unknown option: '.$option.'. Use --help.');
            return 1;
        }
    }
    $root = dirname(__DIR__);
    $offline = in_array('--offline', $options, true);
    $plan = webengineRegressionPlan($options, $root);
    if(in_array('--list', $options, true)) {
        echo $offline ? "Offline plan (no checks executed):\n" : "Legacy plan (no checks executed):\n";
        foreach($plan as $check) echo '['.$check['family'].'] '.$check['name'].PHP_EOL;
        if($offline) echo "Excluded: installed configuration validation, HTTP/loopback servers, MSSQL, provider transports and maintenance tools.\n";
        if($offline && in_array('--node', $options, true)) echo "Unavailable fixture excluded: sidebar-performance-ui.js (missing templates/default/inc/modules/sidebar-d.php).\n";
        return 0;
    }
    if($execute === null && $offline) {
        return webengineRunOfflineParallel($plan, $root, $reportFailure);
    }
    $execute = $execute ?? static function(array $command, string $name) use($root): int {
        $process = proc_open($command, [0=>['pipe','r'], 1=>STDOUT, 2=>STDERR], $pipes, $root);
        if(!is_resource($process)) throw new RuntimeException('Could not start '.$name);
        fclose($pipes[0]);
        return proc_close($process);
    };
    try {
        foreach($plan as $check) {
            echo "\n=== ".$check['name']." ===\n";
            $status = $execute($check['command'], $check['name']);
            if($status !== 0) throw new RuntimeException($check['name'].' failed with exit code '.$status);
        }
        echo "\nAll selected checks passed.\n";
        return 0;
    } catch(Throwable $error) {
        $reportFailure($error->getMessage());
        return 1;
    }
}

/** Parallel execution for isolated offline suites while preserving exact sequential output and failure order. */
function webengineRunOfflineParallel(array $plan, string $root, callable $reportFailure): int {
    $total = count($plan);
    $queue = array_keys($plan);
    // Start the two multi-worker aggregate suites first so their wall time overlaps with single-process suites.
    usort($queue, static function(int $a, int $b) use($plan): int {
        $heavyA = in_array($plan[$a]['name'], ['game-profile-support.php', 'kayito-support.php', 'entry-diagnostics.php'], true) ? 0 : 1;
        $heavyB = in_array($plan[$b]['name'], ['game-profile-support.php', 'kayito-support.php', 'entry-diagnostics.php'], true) ? 0 : 1;
        return $heavyA !== $heavyB ? $heavyA <=> $heavyB : $a <=> $b;
    });
    $concurrency = 10;
    $running = [];
    $completed = [];
    $nextPrint = 0;
    try {
        while($nextPrint < $total) {
            while(count($running) < $concurrency && !empty($queue)) {
                $idx = array_shift($queue);
                $check = $plan[$idx];
                $process = proc_open($check['command'], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes, $root, null, ['bypass_shell'=>true]);
                if(!is_resource($process)) throw new RuntimeException('Could not start '.$check['name']);
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $running[$idx] = ['process'=>$process, 'pipes'=>$pipes, 'out'=>'', 'err'=>''];
            }
            foreach($running as $idx => &$job) {
                $outChunk = stream_get_contents($job['pipes'][1]);
                if($outChunk !== false && $outChunk !== '') $job['out'] .= $outChunk;
                $errChunk = stream_get_contents($job['pipes'][2]);
                if($errChunk !== false && $errChunk !== '') $job['err'] .= $errChunk;
                $status = proc_get_status($job['process']);
                if(!$status['running']) {
                    $outRem = stream_get_contents($job['pipes'][1]);
                    if($outRem !== false && $outRem !== '') $job['out'] .= $outRem;
                    $errRem = stream_get_contents($job['pipes'][2]);
                    if($errRem !== false && $errRem !== '') $job['err'] .= $errRem;
                    fclose($job['pipes'][1]);
                    fclose($job['pipes'][2]);
                    $exitCode = proc_close($job['process']);
                    if($status['exitcode'] !== -1) $exitCode = $status['exitcode'];
                    $completed[$idx] = ['status'=>$exitCode, 'out'=>$job['out'], 'err'=>$job['err']];
                    unset($running[$idx]);
                }
            }
            unset($job);
            while(isset($completed[$nextPrint])) {
                $check = $plan[$nextPrint];
                $res = $completed[$nextPrint];
                unset($completed[$nextPrint]);
                echo "\n=== ".$check['name']." ===\n";
                if($res['out'] !== '') fwrite(STDOUT, $res['out']);
                if($res['err'] !== '') fwrite(STDERR, $res['err']);
                if($res['status'] !== 0) {
                    throw new RuntimeException($check['name'].' failed with exit code '.$res['status']);
                }
                ++$nextPrint;
            }
            if($nextPrint < $total && !isset($completed[$nextPrint])) {
                usleep(10000);
            }
        }
        echo "\nAll selected checks passed.\n";
        return 0;
    } catch(Throwable $error) {
        foreach($running as $job) {
            @fclose($job['pipes'][1]);
            @fclose($job['pipes'][2]);
            @proc_terminate($job['process']);
            @proc_close($job['process']);
        }
        $reportFailure($error->getMessage());
        return 1;
    }
}

// Importing the plan for regression fixtures must never launch the actual runner.
if(realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(webengineRegressionMain(array_slice($argv, 1)));
}

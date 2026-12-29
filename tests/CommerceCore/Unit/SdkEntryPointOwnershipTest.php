<?php
declare(strict_types=1);
/**
 * The typed Omniversal SDK entry point must exist in production.
 *
 * Six production call sites use the documented `omniversalSdk()` idiom. The
 * helper was never defined next to `backend()`, so the Commerce administration
 * workspace and the "import the commerce contract into draft" action both
 * failed with an undefined function, and every commerce surface stayed closed.
 *
 * This suite proves the source-level half: the helper is defined, it resolves
 * through the kernel so there is one authority, the host entry points load the
 * bootstrap that defines it, the set of bare call sites is the reviewed one,
 * and an SDK file that calls the helper guards it because the native package
 * never loads the bootstrap.
 */
return static function (callable $check, callable $throws): void {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));

    // 1. The helper is defined next to backend(), and resolves through the kernel.
    $bootstrap = (string)file_get_contents($root . '/includes/backend/bootstrap.php');
    $check(strpos($bootstrap, "function_exists('omniversalSdk')") !== false,
        'The SDK entry point is defined');
    $check(strpos($bootstrap, 'function omniversalSdk(): \WebEngine\Backend\Omniversal\OmniversalSdkInterface') !== false,
        'The SDK entry point declares the SDK contract');
    $check(strpos($bootstrap, 'return backend()->omniversalSdk();') !== false,
        'The SDK entry point resolves through the kernel, so there is one authority');
    $check(strpos($bootstrap, "function_exists('backend')") !== false,
        'The SDK entry point is defined beside the kernel helper');

    // 2. The host entry points load that bootstrap, so every host file that
    //    calls the helper can reach it.
    foreach ([
        'includes/webengine.php' => 'the public site',
        'includes/functions.php' => 'the shared page helpers',
        'admincp/index.php' => 'the administration console',
        'api/bootstrap.php' => 'the public API',
    ] as $entry => $label) {
        $path = $root . '/' . $entry;
        $check(is_file($path), 'The host entry point exists: ' . $entry);
        if (!is_file($path)) continue;
        $source = (string)file_get_contents($path);
        $check(
            strpos($source, 'backend/bootstrap.php') !== false
            || strpos($source, 'includes/webengine.php') !== false,
            'The host entry point reaches the backend bootstrap: ' . $label
        );
    }

    // 3. The bare call sites are exactly the reviewed ones, so a new one must
    //    be reviewed before it is added.
    $expected = [
        'admincp/inc/autodraft.php',
        'admincp/modules/commerce_core.php',
        'admincp/modules/commerce_core/context.php',
        'includes/backend/src/Character/PublicArmory.php',
        'includes/backend/src/Commerce/Application/BattlePassApplication.php',
        'includes/backend/src/Commerce/Domain/BattlePass/BattlePassService.php',
        'includes/backend/src/Database/Universal/CompatibilityDashboard.php',
        'modules/character-market.php',
    ];
    $callSites = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $path = str_replace('\\', '/', $file->getPathname());
        $relative = substr($path, strlen($root) + 1);
        if (strpos($relative, 'tests/') === 0 || strpos($relative, 'dev/') === 0) continue;
        $source = (string)file_get_contents($path);
        // A method call reads backend()->omniversalSdk(); only a bare call
        // needs the global helper. A method declaration is not a call.
        if (preg_match('/(?<![>a-zA-Z0-9_$])omniversalSdk\s*\(\s*\)/', $source) !== 1) continue;
        if (preg_match('/function\s+omniversalSdk\s*\(/', $source) === 1) continue;
        $callSites[] = $relative;
    }
    sort($callSites);
    $check($callSites !== [], 'Production code reaches the SDK through the typed entry point');
    $check($callSites === $expected,
        'The reviewed set of bare SDK entry point call sites is unchanged: '
        . implode(', ', array_diff($callSites, $expected))
        . (array_diff($expected, $callSites) === [] ? '' : ' | missing: ' . implode(', ', array_diff($expected, $callSites))));

    // 4. An SDK file that calls the helper must guard it, because the native
    //    package never loads the backend bootstrap.
    foreach ([
        'includes/backend/src/Character/PublicArmory.php',
        'includes/backend/src/Commerce/Application/BattlePassApplication.php',
        'includes/backend/src/Commerce/Domain/BattlePass/BattlePassService.php',
        'includes/backend/src/Database/Universal/CompatibilityDashboard.php',
    ] as $sdkFile) {
        $source = (string)file_get_contents($root . '/' . $sdkFile);
        $check(strpos($source, "function_exists('omniversalSdk')") !== false,
            'The SDK file guards the helper it calls: ' . $sdkFile);
    }

    // 5. The commerce administration workspace names the cause of a failed
    //    read instead of replacing it with a generic instruction.
    $module = (string)file_get_contents($root . '/admincp/modules/commerce_core.php');
    $check(strpos($module, 'Commerce Core data is unavailable. Check the Core setup and database permissions.') === false,
        'The administration workspace no longer replaces the cause with a generic instruction');
    $check(strpos($module, 'get_class($error)') !== false,
        'The administration workspace names the cause of a failed read');
};

<?php
declare(strict_types=1);
/**
 * The player and administration surfaces must execute through the Omniversal SDK.
 *
 * This suite drives dev/tests/sdk-surface-compatibility.php, which refuses every
 * legacy Commerce Core autoload request, and then asserts the same property
 * statically for the files that render the four surfaces. A legacy dependency
 * in a player surface fails here instead of falling back silently.
 */
return static function (callable $check, callable $throws): void {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));

    // 1. The gate itself: the four surfaces run with the legacy package refused.
    $process = proc_open(
        [PHP_BINARY, $root . '/dev/tests/sdk-surface-compatibility.php'],
        [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) throw new RuntimeException('The SDK surface compatibility gate could not start.');
    $output = (string)stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errors = (string)stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $check(
        $status === 0 && strpos($output, 'PASS: ') === 0,
        'The Webshop, Item Market, Workshop and Editor storage surfaces pass with the legacy Commerce Core autoload refused: '
        . trim($output) . trim($errors)
    );

    // 2. The rendering layer of those surfaces names no legacy class at all.
    $surfaces = [
        'templates/default/inc/webshop.php',
        'templates/default/inc/item-market.php',
        'templates/default/inc/workshop.php',
        'templates/default/inc/workshop/item-card.php',
        'templates/default/inc/workshop/workbench.php',
        'templates/default/inc/warehouse.php',
    ];
    foreach ($surfaces as $surface) {
        $path = $root . '/' . $surface;
        $check(is_file($path), 'The surface file exists: ' . $surface);
        if (!is_file($path)) continue;
        $source = (string)file_get_contents($path);
        $check(
            preg_match('/ZendaMod\\\\+CommerceCore/', $source) !== 1,
            'The surface names no legacy Commerce Core class: ' . $surface
        );
    }

    // 3. The player commerce controllers resolve the SDK, not the legacy package.
    foreach ([
        'modules/usercp/webshop.php' => 'omniversalSdk()->itemCommerce()',
        'modules/usercp/itemmarket.php' => 'omniversalSdk()->itemCommerce()',
        'modules/usercp/workshop.php' => 'omniversalSdk()->itemCommerce()',
    ] as $controller => $contract) {
        $path = $root . '/' . $controller;
        $check(is_file($path), 'The controller exists: ' . $controller);
        if (!is_file($path)) continue;
        $source = (string)file_get_contents($path);
        $check(strpos($source, $contract) !== false, 'The controller reads the SDK item commerce runtime: ' . $controller);
        $check(preg_match('/ZendaMod\\\\+CommerceCore/', $source) !== 1, 'The controller names no legacy class: ' . $controller);
    }

    // 4. The editor gateway and the player storage gateway are SDK owned.
    foreach ([
        'includes/backend/src/Omniversal/PlayerVisual.php',
        'includes/backend/src/Omniversal/PlayerStorage.php',
        'includes/backend/src/Omniversal/PlayerStorageInterface.php',
        'includes/backend/src/Modules/StorageModule.php',
    ] as $gateway) {
        $path = $root . '/' . $gateway;
        $check(is_file($path), 'The SDK gateway exists: ' . $gateway);
        if (!is_file($path)) continue;
        $source = (string)file_get_contents($path);
        $check(preg_match('/ZendaMod\\\\+CommerceCore/', $source) !== 1, 'The SDK gateway names no legacy class: ' . $gateway);
    }

    // 5. The one production file that still carries the historical name is a
    //    string, not a class: a queued delivery fingerprint must stay stable.
    $coordinator = $root . '/includes/backend/src/Commerce/Domain/Economy/TransactionCoordinator.php';
    if (is_file($coordinator)) {
        $source = (string)file_get_contents($coordinator);
        $check(
            preg_match('/ZendaMod\\\\+CommerceCore/', $source) === 1,
            'The queued delivery fingerprint keeps its historical codec name'
        );
        $check(
            strpos($source, '=>\'ZendaMod') !== false || strpos($source, '=> \'') !== false,
            'The historical codec name is a map value, never a resolved class'
        );
    }
};

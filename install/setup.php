<?php
/** Optional maintainer utility: enable | disable | status. Web entry needs no CLI activation. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/lib/SetupAccess.php';
$access = new SetupAccess(dirname(__DIR__), defined('ZENDAMU_LICENSE_DOCUMENT_SHA256') ? ZENDAMU_LICENSE_DOCUMENT_SHA256 : null, true);
try {
    $command = $argv[1] ?? 'help';
    if ($command === 'enable') {
        if (isset($argv[2])) throw new InvalidArgumentException('Setup no longer issues access keys. Use enable without extra arguments.');
        $access->enableOwnership();
        echo "File-based setup enabled. Open /install/ and verify a newly downloaded ownership file.\n";
    } elseif ($command === 'disable') { $access->disable(); echo "Setup locked. Existing setup sessions have been revoked.\n"; }
    elseif ($command === 'status') {
        $state = $access->state();
        echo file_exists(dirname(__DIR__).'/includes/config/setup-file-access.disabled') ? "File-based setup disabled.\n" : "File-based setup available. New browser sessions require a fresh ownership file.\n";
    }
    else { echo "Usage: php install/setup.php enable\n       php install/setup.php disable\n       php install/setup.php status\n"; if ($command !== 'help') exit(1); }
} catch (Throwable $error) { fwrite(STDERR, $error->getMessage().PHP_EOL); exit(1); }

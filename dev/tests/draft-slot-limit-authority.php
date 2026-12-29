<?php
declare(strict_types=1);
/**
 * Isolated published authority: the activated draft owns the character slot
 * count, and the published constants have one reader.
 *
 * Each mode runs in its own process; the published constants decide which
 * authority is in force and PHP constants cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\Features;
use WebEngine\Backend\Game\PublishedAuthority;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$mode = (string)($argv[1] ?? '');

if ($mode === 'legacy' || $mode === 'draft-declared' || $mode === 'draft-absent') {
    if ($mode !== 'legacy') define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('WEBENGINE_GAME_CAPABILITIES', ['resets' => true]);
    define('WEBENGINE_GAME_LIMITS', $mode === 'draft-declared' ? ['character_slots' => 3, 'guild_members' => 25] : ['guild_members' => 25]);
    // The discovery evidence says five slots; the published limit may say three.
    $registry = new CapabilityRegistry(['flags' => ['resets' => true], 'character_slots_count' => 5]);
    $previous = CapabilityRegistry::active();
    CapabilityRegistry::setActive($registry);
    try {
        $check(PublishedAuthority::isDraft() === ($mode !== 'legacy'), 'The published authority reports the activated draft marker.');
        $check(PublishedAuthority::capabilities() === ['resets' => true], 'The published authority reports the published capabilities.');
        $check((int)(PublishedAuthority::limits()['guild_members'] ?? 0) === 25, 'The published authority reports the published limits.');
        if ($mode === 'draft-declared') {
            $check($registry->characterSlotsCount() === 3, 'The activated draft owns the character slot count.');
            $check(Features::limit('character_slots') === 3, 'The published slot limit answers the slot limit query.');
        } elseif ($mode === 'draft-absent') {
            $check($registry->characterSlotsCount() === 5, 'A draft without a slot limit keeps the discovered character slot count.');
            $check(Features::limit('character_slots') === null,
                'A draft that does not declare a slot limit leaves the published limit unset.');
        } else {
            $check($registry->characterSlotsCount() === 5, 'A legacy installation keeps the discovered character slot count.');
            $check(Features::limit('character_slots') === 5, 'A legacy installation keeps the discovered slot limit answer.');
        }
        $check((int)$registry->toArray()['character_slots_count'] === 5,
            'The persisted registry envelope keeps the discovered slot count.');
    } finally {
        CapabilityRegistry::setActive($previous);
    }
    echo 'PASS: ' . $checks . ' ' . $mode . " published authority checks. Synthetic constants and registry only.\n";
    exit;
}

// Parent: the published authority has one reader for every published decision.
$check(class_exists(PublishedAuthority::class), 'The published authority exists as one reader of the published constants.');
$check(PublishedAuthority::isDraft() === false, 'A runtime without a draft has no draft authority.');
$check(PublishedAuthority::capabilities() === [], 'A runtime without published capabilities reports none.');
$check(PublishedAuthority::limits() === [], 'A runtime without published limits reports none.');
$check(PublishedAuthority::itemFormat() === null, 'A runtime without a published item format reports none.');

$failed = [];
foreach (['legacy', 'draft-declared', 'draft-absent'] as $child) {
    $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated published authority mode: ' . $child);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') $failed[] = $child . ': ' . trim($output . ' ' . $errors);
}
if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));

echo 'PASS: ' . $checks . " published authority checks. Synthetic constants and registry only.\n";

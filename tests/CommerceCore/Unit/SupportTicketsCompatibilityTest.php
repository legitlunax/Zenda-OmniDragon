<?php
declare(strict_types=1);

/**
 * Unit tests for SupportTickets account identity normalization.
 * Ensures compatibility for accounts lacking numeric memb_guid.
 */
return static function(callable $check, callable $throws): void {
    require_once dirname(__DIR__, 3) . '/includes/classes/class.validator.php';
    require_once dirname(__DIR__, 3) . '/includes/classes/class.supporttickets.php';

    // 1. Positive integer user IDs are preserved unchanged
    $check(SupportTickets::normalizeUserId(1234, 'player1') === 1234, 'normalizeUserId preserves positive integer user IDs');
    $check(SupportTickets::normalizeUserId('5678', 'player2') === 5678, 'normalizeUserId preserves string integer user IDs');

    // 2. Missing, zero, or null user ID falls back to deterministic hash of username
    $hash1 = SupportTickets::normalizeUserId(0, 'kayito_user');
    $check($hash1 > 0, 'Deterministic ID is strictly positive');
    $check($hash1 <= 2000000000, 'Deterministic ID fits inside MSSQL standard integer (<= 2,000,000,000)');

    // 3. Determinism: identical username produces exact same ID
    $hash2 = SupportTickets::normalizeUserId(null, 'kayito_user');
    $check($hash1 === $hash2, 'Deterministic ID is consistent across multiple calls with same username');

    // 4. Distinct usernames produce distinct IDs
    $hash3 = SupportTickets::normalizeUserId(null, 'another_user');
    $check($hash1 !== $hash3, 'Distinct usernames produce distinct normalized IDs');

    // 5. Empty username and missing ID safely returns 0
    $check(SupportTickets::normalizeUserId(0, '') === 0, 'Empty username and zero ID returns 0');
    $check(SupportTickets::normalizeUserId(null, null) === 0, 'Null ID and null username returns 0');
};


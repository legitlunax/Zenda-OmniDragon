<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Unsafe mode allows the item serial generator.
 *
 * The item serial generator is the one thing a commerce surface cannot work
 * without: every item that leaves a vault needs a serial. The platform refuses
 * to mint one unless the allocator is reviewed - the procedure text must be
 * covered by a reviewed registry entry, so a changed procedure cannot keep
 * its approval.
 *
 * Unsafe mode is the owner's alternative: the allocator is *found* and its
 * procedure text is *read*, but its fingerprint is unknown, so the allocation
 * runs without a reviewed contract. That is a real risk, which is why it is
 * the owner's explicit statement and not a default.
 *
 * This fixture proves the boundary precisely: the override opens the
 * allocation for an unknown fingerprint, and it never opens one for a known
 * mismatch.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\Commerce\AdapterFactory;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;

$checks = 0;
function serialCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

/** The procedure the deployment holds, and the reviewed registry entry that covers it. */
$definition = 'CREATE PROCEDURE dbo.WZ_GetItemSerial @type int AS SELECT ItemCount FROM GameServerInfo WHERE ID = 1;';

$connection = new class ($definition) implements SqlConnectionInterface {
    public array $reads = [];
    public function __construct(private string $definition) {}
    public function driver(): string { return 'pdo_sqlsrv'; }
    public function inTransaction(): bool { return false; }
    public function fetchOne(string $sql, array $params = []): ?array {
        $this->reads[] = $sql;
        if (stripos($sql, 'AS module_definition') !== false) {
            return ['module_definition' => $this->definition];
        }
        return null;
    }
    public function fetchAll(string $sql, array $params = []): array { $row = $this->fetchOne($sql, $params); return $row === null ? [] : [$row]; }
    public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this fixture.'); }
    public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this fixture.'); }
};

$settings = Presets::defaults('muemu');
$settings['game_database'] = 'MuOnline';
$settings['account_database'] = 'MuOnline';
$settings['enabled'] = true;
$settings['format_verified'] = true;
$settings['serial'] = ['schema' => 'dbo', 'procedure' => 'WZ_GetItemSerial', 'column' => 'ItemSerial', 'argument' => null, 'bits' => 32];

// --- Safe mode: the allocator is not reviewed, so the generator is refused. ---
$safe = $settings;
$safe['allow_unreviewed_serial_allocator'] = false;
$safeAdapter = AdapterFactory::create($connection, $safe, []);
$safeReport = $safeAdapter->serialDiagnostics();
serialCheck($safeReport['allocation_allowed'] === false, 'Safe mode refuses the item serial generator without a reviewed allocator contract.');
serialCheck($safeReport['override_enabled'] === false, 'Safe mode does not carry the unsafe override.');

// --- Unsafe mode: the owner accepted the risk, so the generator runs. -------
$unsafeContract = ['commerce_mode' => ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator for this deployment.']];
$unsafe = CommerceMode::apply($settings, $unsafeContract);
serialCheck($unsafe['allow_unreviewed_serial_allocator'] === true, 'Unsafe mode carries the unsafe allocator override.');
$unsafeAdapter = AdapterFactory::create($connection, $unsafe, []);
$unsafeReport = $unsafeAdapter->serialDiagnostics();
serialCheck($unsafeReport['override_enabled'] === true, 'The runtime sees the unsafe override.');
serialCheck($unsafeReport['override_active'] === true, 'The unsafe override is active for an allocator with an unknown fingerprint.');
serialCheck($unsafeReport['allocation_allowed'] === true, 'Unsafe mode allows the item serial generator to run.');
serialCheck($unsafeReport['contract_verified'] === false, 'The unsafe override never pretends the allocator was reviewed.');

// --- The override never opens a known mismatch. ------------------------------
// The reviewed registry covers this exact procedure, but its entry disagrees
// about the result width: a known mismatch is never opened by the override.
$known = [hash('sha256', $definition) => ['profile' => 'muemu', 'bits' => 64, 'result_column' => 'ItemSerial', 'fingerprint' => $definition]];
$mismatchAdapter = AdapterFactory::create($connection, $unsafe, $known);
$mismatchReport = $mismatchAdapter->serialDiagnostics();
serialCheck($mismatchReport['allocation_allowed'] === false, 'A reviewed entry that does not cover the procedure keeps the generator blocked.');
serialCheck($mismatchReport['override_active'] === false, 'The unsafe override does not open a known mismatch.');

// --- A missing procedure stays blocked in every mode. -----------------------
$missing = new class implements SqlConnectionInterface {
    public function driver(): string { return 'pdo_sqlsrv'; }
    public function inTransaction(): bool { return false; }
    public function fetchOne(string $sql, array $params = []): ?array { return null; }
    public function fetchAll(string $sql, array $params = []): array { return []; }
    public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this fixture.'); }
    public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this fixture.'); }
};
$missingReport = AdapterFactory::create($missing, $unsafe, [])->serialDiagnostics();
serialCheck($missingReport['allocation_allowed'] === false, 'A deployment without the allocator keeps the generator blocked, even in unsafe mode.');

echo 'PASS: ' . $checks . " unsafe mode serial generator checks. Synthetic deployment; no database, HTTP, activation or installed configuration.\n";

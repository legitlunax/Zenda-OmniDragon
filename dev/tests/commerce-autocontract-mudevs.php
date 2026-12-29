<?php
declare(strict_types=1);
/**
 * CommerceCore allocator authorization, MuDevS21 compatibility and database
 * discovery suite.
 *
 * The allocator is authorized by an exact reviewed deployment contract, not
 * by a procedure-text heuristic. This suite proves the heuristic can only
 * report a candidate, that nothing can persist a generated approval, and that
 * discovery stays a disabled, unverified proposal.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use ZendaMod\CommerceCore\Domain\Diagnostics\SerialAutoContract;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaDiagnosticService;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaAutoDetector;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Domain\Items\Hex32ByteCodec;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;

$checks = 0;
function testCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
}

// -------------------------------------------------------------
// 1. Allocator candidate classification and the absence of approval
// -------------------------------------------------------------
$standardWZSerial = "
CREATE PROCEDURE [dbo].[WZ_GetItemSerial]
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @ItemSerial int;
    UPDATE GameServerInfo SET @ItemSerial = ItemSerial = ItemSerial + 1;
    SELECT @ItemSerial AS ItemSerial;
END
";

$bigintWZSerial = "
CREATE PROCEDURE [dbo].[WZ_GetItemSerial]
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @ItemSerial bigint;
    UPDATE [GameServerInfo] SET @ItemSerial = ItemSerial = ItemSerial + 1;
    SELECT @ItemSerial AS [ItemSerial];
END
";

$unsafeSerial = "
CREATE PROCEDURE [dbo].[WZ_GetItemSerial]
AS
BEGIN
    DECLARE @ItemSerial int;
    SELECT @ItemSerial = ItemSerial FROM GameServerInfo;
    UPDATE GameServerInfo SET ItemSerial = @ItemSerial + 1;
    SELECT @ItemSerial AS ItemSerial;
END
";

testCheck(SerialAutoContract::isConcurrencySafe($standardWZSerial, 'ItemSerial'), 'Standard atomic WZ_GetItemSerial is classified as an atomic candidate.');
testCheck(SerialAutoContract::isConcurrencySafe($bigintWZSerial, 'ItemSerial'), 'BigInt 64-bit atomic WZ_GetItemSerial is classified as an atomic candidate.');
testCheck(!SerialAutoContract::isConcurrencySafe($unsafeSerial, 'ItemSerial'), 'Unguarded SELECT-then-UPDATE is rejected as a candidate.');

$contractResult = SerialAutoContract::createContract($bigintWZSerial, 'mudevs', 64, 'ItemSerial', 'dbo.WZ_GetItemSerial');
testCheck(strlen($contractResult['hash']) === 64, 'Candidate fingerprint is a valid 64-char sha256.');
testCheck($contractResult['hash'] === hash('sha256', $bigintWZSerial), 'Candidate fingerprint matches the exact procedure definition.');
testCheck($contractResult['contract']['bits'] === 64, 'Candidate bits match 64.');
testCheck($contractResult['contract']['result_column'] === 'ItemSerial', 'Candidate column is ItemSerial.');
testCheck(!empty($contractResult['contract']['review_required']), 'A candidate is explicitly marked as requiring review.');
testCheck(empty($contractResult['contract']['auto_contract']), 'A candidate never claims to be an approved contract.');
testCheck(!method_exists(SerialAutoContract::class, 'persistContract'), 'The allocator helper cannot persist a generated approval.');
testCheck(!method_exists(SerialAutoContract::class, 'publishAtomically'), 'The allocator helper cannot write the registry.');

// The historical generated registry stays on disk for reference, but it is not
// a trust boundary: only the reviewed source registry may authorize allocation.
$dynamicRegistry = $root . '/includes/commerce-core/Resources/serial-allocators-dynamic.php';
testCheck(is_file($dynamicRegistry), 'The historical generated registry is still present for reference.');
$dynamicBefore = hash_file('sha256', $dynamicRegistry);
$reviewedRegistry = require $root . '/includes/commerce-core/Resources/serial-allocators.php';
testCheck(is_array($reviewedRegistry) && $reviewedRegistry !== [], 'The reviewed source registry holds the deployment contracts.');
foreach ($reviewedRegistry as $hash => $entry) {
    testCheck(preg_match('/^[a-f0-9]{64}$/D', (string)$hash) === 1, 'A reviewed contract is keyed by the exact procedure fingerprint.');
    testCheck(isset($entry['profile'], $entry['bits'], $entry['result_column']), 'A reviewed contract states its profile, width and result column.');
}

// -------------------------------------------------------------
// 2. Mock SQL Connection for SchemaDiagnosticService with WZ_GetItemSerial
// -------------------------------------------------------------
final class MockSerialConnection implements SqlConnectionInterface
{
    private string $procDef;
    public function __construct(string $procDef) { $this->procDef = $procDef; }
    public function driver(): string { return 'pdo_sqlsrv'; }
    public function execute(string $sql, array $parameters = []): int { return 1; }
    public function fetchOne(string $sql, array $parameters = []): ?array {
        if (strpos($sql, 'sys.sql_modules') !== false) {
            return ['module_definition' => $this->procDef];
        }
        if (strpos($sql, 'EngineEdition') !== false) {
            return ['engine_edition' => 3, 'database_name' => 'MuOnline31'];
        }
        return null;
    }
    public function fetchAll(string $sql, array $parameters = []): array {
        if (strpos($sql, 'sys.databases') !== false) {
            return [
                ['name' => 'master'],
                ['name' => 'tempdb'],
                ['name' => 'MuOnline31'],
                ['name' => 'MuOnline'],
                ['name' => 'Me_MuOnline'],
            ];
        }
        return [];
    }
    public function transaction(callable $operation) { return $operation(); }
    public function inTransaction(): bool { return false; }
}

$mockConn = new MockSerialConnection($bigintWZSerial);
$diagSettings = [
    'profile' => 'mudevs',
    'game_database' => 'MuOnline31',
    'serial' => ['schema' => 'dbo', 'procedure' => 'WZ_GetItemSerial', 'bits' => 64, 'column' => 'ItemSerial'],
];
$diagService = new SchemaDiagnosticService($mockConn, $diagSettings);
$serialReport = $diagService->inspectSerialAllocator([]);
testCheck($serialReport['ok'] === false, 'An unreviewed allocator never authorizes allocation.');
testCheck($serialReport['code'] === 'serial.contract_unverified', 'An unreviewed allocator reports contract_unverified.');
testCheck(!empty($serialReport['definition_hash']), 'Definition hash is populated.');
testCheck($serialReport['definition_hash'] === hash('sha256', $bigintWZSerial), 'The report exposes the exact fingerprint an operator has to review.');
$approvedReport = $diagService->inspectSerialAllocator([
    hash('sha256', $bigintWZSerial) => ['profile' => 'mudevs', 'bits' => 64, 'result_column' => 'ItemSerial'],
]);
testCheck($approvedReport['ok'] === true, 'An exact reviewed deployment contract authorizes allocation.');
testCheck($approvedReport['code'] === 'serial.contract_verified', 'A reviewed contract reports contract_verified.');
testCheck(hash_file('sha256', $dynamicRegistry) === $dynamicBefore, 'Diagnostics never write the generated registry.');

// -------------------------------------------------------------
// 3. MuDevS21 Database Compatibility & format.writer
// -------------------------------------------------------------
$mudevsDefaults = Presets::defaults('mudevs');
testCheck($mudevsDefaults['game_database'] === 'MuOnline', 'Presets does not hardcode MuOnline(MuDevsS21) database name.');
testCheck($mudevsDefaults['item_bytes'] === 25, 'MuDevs stores 25-byte cells.');
testCheck($mudevsDefaults['codec'] === 'mudevs-25', 'MuDevs codec is mudevs-25.');
testCheck($mudevsDefaults['codec_layout']['id'] === 'mudevs-s21-25byte-v1', 'MuDevs default layout is mudevs-s21-25byte-v1.');
testCheck(empty($mudevsDefaults['capabilities']['write_supported']), 'MuDevs stays read-only until a writer is verified against the deployment.');

// Test MappingValidator with mudevs settings
$customDbSettings = [
    'profile' => 'mudevs',
    'enabled' => false,
    'format_verified' => true,
    'game_database' => 'MuOnline31', // Custom arbitrary database name
    'account_database' => 'MuOnline31',
    'item_bytes' => 25,
    'codec' => 'mudevs-25',
    'disconnect_grace_seconds' => 60,
    'mappings' => $mudevsDefaults['mappings'],
    'currencies' => [],
    'serial' => ['schema' => 'dbo', 'procedure' => 'WZ_GetItemSerial', 'column' => 'ItemSerial', 'argument' => null, 'bits' => 32],
    'disconnect_procedure' => ['schema' => 'dbo', 'procedure' => 'WZ_DISCONNECT_MEMB'],
    'offline_activity' => [],
    'codec_layout' => ['id' => 'mudevs-s21-25byte-v1'],
    'subsystems' => ['storage' => true, 'economy' => true, 'recipes' => true],
];
$validatedSettings = MappingValidator::validate($customDbSettings);
testCheck($validatedSettings['capabilities']['write_supported'] === false, 'MappingValidator keeps an unverified 25-byte layout read-only.');

// Test Hex32ByteCodec with reviewed mudevs-s21-32byte-v1 layout
$registry = require $root . '/includes/commerce-core/Resources/codec-layouts.php';
testCheck(isset($registry['mudevs-s21-25byte-v1']), 'codec-layouts.php contains mudevs-s21-25byte-v1.');
testCheck(empty($registry['mudevs-s21-25byte-v1']['verified_by_deployment']), 'The 25-byte MuDevs layout is not marked as deployment verified.');
testCheck(!empty($registry['mudevs-s21-32byte-v1']['verified_by_deployment']), 'mudevs-s21-32byte-v1 is verified_by_deployment.');

$codec32 = new Hex32ByteCodec($registry['mudevs-s21-32byte-v1']);
testCheck($codec32->writable() === true, 'Hex32ByteCodec is writable with mudevs-s21-32byte-v1 layout.');
testCheck($codec32->byteSize() === 32, 'Hex32ByteCodec byteSize is 32.');

// Round-trip test with Hex32ByteCodec
$itemVector = [
    'group' => 0,
    'index' => 16,
    'level' => 15,
    'durability' => 255,
    'serial' => '123456789012345',
    'skill' => true,
    'luck' => true,
    'additional' => 7,
    'excellent' => 63,
    'ancient' => 0,
    'harmony' => 0,
    'option380' => false,
    'sockets' => [255, 255, 255, 255, 255],
];
$encoded = $codec32->encode($itemVector);
testCheck(strlen($encoded) === 32, 'Encoded item length is 32 bytes.');
$decoded = $codec32->decode($encoded);
testCheck($decoded !== null, 'Decoded item is non-null.');
testCheck($decoded['group'] === 0 && $decoded['index'] === 16, 'Decoded group and index match.');
testCheck($decoded['level'] === 15, 'Decoded level is 15.');
testCheck((string)$decoded['serial'] === '123456789012345', '64-bit serial round-trips losslessly.');

// -------------------------------------------------------------
// 4. Available Databases in Discovery (No Fake Templates)
// -------------------------------------------------------------
$autoDetector = new SchemaAutoDetector($mockConn);
$discoveredDbs = $autoDetector->discoverDatabases();
testCheck(in_array('MuOnline31', $discoveredDbs, true), 'Discovered databases include connected database MuOnline31.');
testCheck(in_array('MuOnline', $discoveredDbs, true), 'Discovered databases include MuOnline.');
testCheck(!in_array('master', array_map('strtolower', $discoveredDbs), true), 'System databases are excluded from discovery.');
testCheck(!in_array('tempdb', array_map('strtolower', $discoveredDbs), true), 'System databases are excluded from discovery.');

// Discovery proposes mappings; it never certifies a GameServer writer.
$discovery = $autoDetector->detect(['game_database' => 'MuOnline31', 'account_database' => 'MuOnline31']);
testCheck($discovery['settings']['enabled'] === false, 'A detected draft stays disabled.');
testCheck($discovery['settings']['format_verified'] === false, 'A detected draft is not format verified.');
testCheck($discovery['settings']['format_evidence'] === '', 'A detected draft carries no verification evidence.');

echo 'PASS: ' . $checks . ' CommerceCore allocator authorization, MuDevS21 compatibility, and database discovery checks.' . PHP_EOL;


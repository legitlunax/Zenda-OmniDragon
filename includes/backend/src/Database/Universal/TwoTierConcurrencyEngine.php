<?php
declare(strict_types=1);

namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Omniversal\Accounts\OfflineProof;

/**
 * Two-Tier Database Concurrency Engine for MU Online & OmniDragon CMS.
 *
 * Implements a strict Two-Tier Concurrency Architecture for MSSQL:
 * 1. Tier 1 — Zero-Freeze Read Tier (`WITH (NOLOCK)`):
 *    Non-blocking dirty reads for public portals, rankings, market listings,
 *    character armories, and AdminCP inspection views. Never blocks or waits
 *    on active GameServer or web transactions.
 * 2. Tier 2 — Pessimistic Row-Level Mutation Tier (`WITH (ROWLOCK, UPDLOCK, HOLDLOCK)`):
 *    Isolated, atomic, row-level pessimistic locks with deterministic lock ordering,
 *    bounded lock timeouts (`SET LOCK_TIMEOUT`), transaction-scoped offline account
 *    enforcement (`MEMB_STAT`), and Compare-And-Swap (CAS) binary/balance verification.
 */
final class TwoTierConcurrencyEngine
{
    public const HINT_READ_NOLOCK = 'WITH (NOLOCK)';
    public const HINT_WRITE_ROWLOCK = 'WITH (ROWLOCK, UPDLOCK, HOLDLOCK)';
    public const DEFAULT_LOCK_TIMEOUT_MS = 3000;
    public const MAX_CURRENCY_BALANCE = 2000000000;

    /**
     * Canonical lock acquisition hierarchy across domains.
     * Every multi-table transaction MUST acquire locks in ascending rank order
     * to make AB-BA deadlocks mathematically impossible.
     *
     * @var array<string, int>
     */
    public const CANONICAL_LOCK_ORDER = [
        'online_status' => 10,
        'account' => 20,
        'vip' => 30,
        'currency' => 40,
        'warehouse' => 50,
        'ext_warehouse' => 60,
        'character' => 70,
    ];

    private ConnectionProvider $connections;
    private UniversalDataAccess $dataAccess;
    /** @var array<string, mixed> */
    private array $mapping;
    /** @var array<string, mixed> */
    private array $policy;

    /**
     * Active transaction lock stack for deadlock-order verification.
     *
     * @var array<int, array{domain: string, rank: int, key: string}>
     */
    private array $activeLockStack = [];

    private bool $inManagedMutation = false;

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $policy
     */
    public function __construct(
        ConnectionProvider $connections,
        UniversalDataAccess $dataAccess,
        array $mapping = [],
        array $policy = []
    ) {
        $this->connections = $connections;
        $this->dataAccess = $dataAccess;
        $this->mapping = $mapping !== [] ? $mapping : $dataAccess->mapping();
        $this->policy = $policy;
    }

    // =========================================================================
    // TIER 1: ZERO-FREEZE READ TIER (WITH (NOLOCK))
    // =========================================================================

    /**
     * Guardrail: Ensure Tier 1 dirty reads (`WITH (NOLOCK)`) are never used inside
     * an active Tier 2 mutation transaction to compute financial or inventory state.
     */
    public function assertSafeForDirtyRead(?\dB $db = null): void
    {
        if ($this->inManagedMutation || ($db !== null && $db->inTransaction())) {
            throw new \LogicException(
                'Concurrency violation: Tier 1 dirty reads (WITH (NOLOCK)) are forbidden inside an active Tier 2 mutation transaction.'
            );
        }
    }

    /**
     * Inject `WITH (NOLOCK)` hints onto `FROM [table]` and `JOIN [table]` clauses
     * of a read-only `SELECT` statement if not already hinted.
     */
    public static function injectNoLockHints(string $sql): string
    {
        $trimmed = ltrim($sql);
        if (stripos($trimmed, 'SELECT ') !== 0) {
            throw new \InvalidArgumentException('Tier 1 WITH (NOLOCK) hints can only be applied to SELECT queries.');
        }
        if (preg_match('/\bWITH\s*\(\s*(?:UPDLOCK|HOLDLOCK|XLOCK|TABLOCKX)\b/i', $trimmed) === 1) {
            throw new \InvalidArgumentException('Cannot inject WITH (NOLOCK) into a query that already specifies pessimistic lock hints.');
        }

        return (string)preg_replace_callback(
            '/\b(FROM|JOIN)\s+((?:(?:\[[A-Za-z0-9_-]+\]|[A-Za-z_][A-Za-z0-9_]*)\.)*(?:\[[A-Za-z0-9_]+\]|[A-Za-z_][A-Za-z0-9_]*))(?:\s+(?:AS\s+)?([A-Za-z_][A-Za-z0-9_]*))?(?!\s+WITH\s*\()/i',
            static function (array $matches): string {
                $keyword = $matches[1];
                $table = $matches[2];
                $alias = isset($matches[3]) && $matches[3] !== '' ? $matches[3] : '';
                $reserved = ['WHERE', 'ON', 'INNER', 'LEFT', 'RIGHT', 'FULL', 'CROSS', 'JOIN', 'ORDER', 'GROUP', 'HAVING', 'UNION', 'WITH'];
                if ($alias !== '' && in_array(strtoupper($alias), $reserved, true)) {
                    return $keyword . ' ' . $table . ' WITH (NOLOCK) ' . $alias;
                }
                if ($alias !== '') {
                    return $keyword . ' ' . $table . ' ' . $alias . ' WITH (NOLOCK)';
                }
                return $keyword . ' ' . $table . ' WITH (NOLOCK)';
            },
            $sql
        );
    }

    /**
     * Tier 1 non-blocking read of account core information (`MEMB_INFO WITH (NOLOCK)`).
     *
     * @return array<string, mixed>|null
     */
    public function readAccountNoLock(string $account): ?array
    {
        $account = $this->normalizeIdentifier($account, 'account');
        $connName = $this->domainConnection('account', 'Me_MuOnline', '_TBL_MI_');
        $db = $this->connections->get($connName);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($this->domainTable('account', '_TBL_MI_', 'MEMB_INFO'));
        $idCol = $this->quote($this->domainColumn('account', 'username', '_CLMN_USERNM_', 'memb___id'));

        $select = [$idCol . ' AS [account_id]'];
        foreach ([
            'member_guid' => ['_CLMN_MEMBID_', 'guid'],
            'email' => ['_CLMN_EMAIL_', 'email'],
            'block_code' => ['_CLMN_BLOCCODE_', 'block_code'],
        ] as $role => [$const, $alias]) {
            $col = $this->tryDomainColumn('account', $role, $const);
            if ($col !== null) {
                $select[] = $this->quote($col) . ' AS [' . $alias . ']';
            }
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $idCol . ' = ?';
        $row = $db->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return null;
        }

        return [
            'account_id' => (string)($row['account_id'] ?? $account),
            'guid' => isset($row['guid']) ? (int)$row['guid'] : null,
            'email' => isset($row['email']) ? (string)$row['email'] : null,
            'block_code' => isset($row['block_code']) ? (int)$row['block_code'] : 0,
        ];
    }

    /**
     * Tier 1 non-blocking read of account online state (`MEMB_STAT WITH (NOLOCK)`).
     * For UI display only; never use this to authorize an asset mutation.
     *
     * @return array{online: bool, connect_stat: int, server: ?string, ip: ?string}
     */
    public function readOnlineStatusNoLock(string $account): array
    {
        $account = $this->normalizeIdentifier($account, 'account');
        $connName = $this->domainConnection('online_status', 'Me_MuOnline', '_TBL_MS_');
        $db = $this->connections->get($connName);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($this->domainTable('online_status', '_TBL_MS_', 'MEMB_STAT'));
        $idCol = $this->quote($this->domainColumn('online_status', 'account_id', '_CLMN_MS_MEMBID_', 'memb___id'));
        $statCol = $this->quote($this->domainColumn('online_status', 'connect_stat', '_CLMN_CONNSTAT_', 'ConnectStat'));

        $select = [$statCol . ' AS [connect_stat]'];
        $srvCol = $this->tryDomainColumn('online_status', 'server_name', '_CLMN_MS_GS_');
        if ($srvCol !== null) {
            $select[] = $this->quote($srvCol) . ' AS [server]';
        }
        $ipCol = $this->tryDomainColumn('online_status', 'ip', '_CLMN_MS_IP_');
        if ($ipCol !== null) {
            $select[] = $this->quote($ipCol) . ' AS [ip]';
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $idCol . ' = ?';
        $row = $db->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return ['online' => false, 'connect_stat' => 0, 'server' => null, 'ip' => null];
        }

        $stat = (int)($row['connect_stat'] ?? 0);
        return [
            'online' => $stat === 1,
            'connect_stat' => $stat,
            'server' => isset($row['server']) ? trim((string)$row['server']) : null,
            'ip' => isset($row['ip']) ? trim((string)$row['ip']) : null,
        ];
    }

    /**
     * Tier 1 non-blocking read of character summary (`Character WITH (NOLOCK)`).
     *
     * @return array<string, mixed>|null
     */
    public function readCharacterNoLock(string $character, ?string $account = null): ?array
    {
        $character = $this->normalizeIdentifier($character, 'character');
        $connName = $this->domainConnection('character', 'MuOnline', '_TBL_CHR_');
        $db = $this->connections->get($connName);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $nameCol = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $accCol = $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'));
        $classCol = $this->quote($this->domainColumn('character', 'class', '_CLMN_CHR_CLASS_', 'Class'));
        $lvlCol = $this->quote($this->domainColumn('character', 'level', '_CLMN_CHR_LVL_', 'cLevel'));
        $zenCol = $this->quote($this->domainColumn('character', 'zen', '_CLMN_CHR_ZEN_', 'Money'));

        $select = [
            $nameCol . ' AS [name]',
            $accCol . ' AS [account_id]',
            $classCol . ' AS [class]',
            $lvlCol . ' AS [level]',
            $zenCol . ' AS [zen]',
        ];

        $where = $nameCol . ' = ?';
        $params = [$character];
        if ($account !== null && $account !== '') {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $this->normalizeIdentifier($account, 'account');
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $where;
        $row = $db->fetchOneOrFail($sql, $params);
        if (!is_array($row)) {
            return null;
        }

        return CharacterRowNormalizer::normalize($row);
    }

    /**
     * Tier 1 non-blocking read of all characters belonging to an account (`Character WITH (NOLOCK)`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function readAccountCharactersNoLock(string $account): array
    {
        $account = $this->normalizeIdentifier($account, 'account');
        $connName = $this->domainConnection('character', 'MuOnline', '_TBL_CHR_');
        $db = $this->connections->get($connName);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $nameCol = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $accCol = $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'));
        $classCol = $this->quote($this->domainColumn('character', 'class', '_CLMN_CHR_CLASS_', 'Class'));
        $lvlCol = $this->quote($this->domainColumn('character', 'level', '_CLMN_CHR_LVL_', 'cLevel'));
        $zenCol = $this->quote($this->domainColumn('character', 'zen', '_CLMN_CHR_ZEN_', 'Money'));

        $sql = 'SELECT ' . $nameCol . ' AS [name], ' . $accCol . ' AS [account_id], '
            . $classCol . ' AS [class], ' . $lvlCol . ' AS [level], ' . $zenCol . ' AS [zen] '
            . 'FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $accCol . ' = ? ORDER BY ' . $nameCol . ' ASC';

        $rows = $db->fetchAllOrFail($sql, [$account]);
        if (!is_array($rows)) {
            return [];
        }

        return array_map([CharacterRowNormalizer::class, 'normalize'], $rows);
    }

    /**
     * Tier 1 non-blocking read of currency balance (`WITH (NOLOCK)`).
     */
    public function readCurrencyNoLock(string $account, string $currency, ?string $character = null): int
    {
        $descriptor = CurrencyMap::descriptor($currency, $this->mapping);
        if ($descriptor === null) {
            return 0;
        }

        $targetId = ($descriptor['scope'] === 'character') ? (string)$character : $account;
        $targetId = trim($targetId);
        if ($targetId === '') {
            return 0;
        }

        $db = $this->connections->get($descriptor['connection']);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($descriptor['table']);
        $idCol = $this->quote($descriptor['identifier_column']);
        $valCol = $this->quote($descriptor['value_column']);

        $sql = 'SELECT ' . $valCol . ' AS [balance] FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $idCol . ' = ?';
        $row = $db->fetchOneOrFail($sql, [$targetId]);
        if (!is_array($row)) {
            return 0;
        }

        return (int)($row['balance'] ?? $row['BALANCE'] ?? 0);
    }

    /**
     * Tier 1 non-blocking read of raw container hex/binary (`warehouse`, `ExtWarehouse`, `Character.Inventory`)
     * using `WITH (NOLOCK)` for zero-freeze armory and AdminCP viewers.
     *
     * @return array{account_id: string, identifier: string, hex_blob: string, binary: string, money: int}|null
     */
    public function readContainerBlobNoLock(
        string $account,
        string $containerType = 'warehouse',
        ?string $character = null,
        int $vaultId = 0
    ): ?array {
        $account = $this->normalizeIdentifier($account, 'account');
        $spec = $this->resolveContainerSpec($account, $containerType, $character, $vaultId);
        $db = $this->connections->get($spec['connection']);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($spec['table']);
        $idCol = $this->quote($spec['identifier_column']);
        $accCol = $this->quote($spec['account_column']);
        $binCol = $this->quote($spec['binary_column']);
        $moneySelect = $spec['money_column'] !== null ? ($this->quote($spec['money_column']) . ' AS [money]') : '0 AS [money]';

        $where = $idCol . ' = ?';
        $params = [$spec['identifier_value']];
        if ($spec['identifier_column'] !== $spec['account_column']) {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $account;
        }
        if ($spec['vault_column'] !== null) {
            $where .= ' AND ' . $this->quote($spec['vault_column']) . ' = ?';
            $params[] = $vaultId;
        }

        $sql = 'SELECT ' . $idCol . ' AS [id_val], ' . $accCol . ' AS [account_id], '
            . 'CONVERT(varchar(max), ' . $binCol . ', 2) AS [hex_blob], ' . $moneySelect
            . ' FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $where;

        $row = $db->fetchOneOrFail($sql, $params);
        if (!is_array($row)) {
            return null;
        }

        $hex = trim((string)($row['hex_blob'] ?? $row['HEX_BLOB'] ?? ''));
        if (stripos($hex, '0x') === 0) {
            $hex = substr($hex, 2);
        }
        $binary = $hex !== '' ? (string)@hex2bin($hex) : '';

        return [
            'account_id' => trim((string)($row['account_id'] ?? $row['ACCOUNT_ID'] ?? $account)),
            'identifier' => trim((string)($row['id_val'] ?? $row['ID_VAL'] ?? $spec['identifier_value'])),
            'hex_blob' => strtoupper($hex),
            'binary' => $binary,
            'money' => (int)($row['money'] ?? $row['MONEY'] ?? 0),
        ];
    }

    /**
     * Tier 1 non-blocking read of VIP subscription status & expiration (`T_VIPList WITH (NOLOCK)`).
     *
     * @return array{account_id: string, vip_type: int, vip_date: mixed}|null
     */
    public function readVipStatusNoLock(string $account): ?array
    {
        $account = $this->normalizeIdentifier($account, 'account');
        $connName = $this->domainConnection('vip', 'Me_MuOnline', '_TBL_VIP_');
        $db = $this->connections->get($connName);
        $this->assertSafeForDirtyRead($db);

        $table = $this->quote($this->domainTable('vip', '_TBL_VIP_', 'T_VIPList'));
        $idCol = $this->quote($this->domainColumn('vip', 'account_id', '_CLMN_VIP_ID_', 'AccountID'));
        $typeCol = $this->quote($this->domainColumn('vip', 'vip_type', '_CLMN_VIP_TYPE_', 'Type'));
        $dateCol = $this->quote($this->domainColumn('vip', 'vip_date', '_CLMN_VIP_DATE_', 'Date'));

        $sql = 'SELECT ' . $idCol . ' AS [account_id], ' . $typeCol . ' AS [vip_type], ' . $dateCol . ' AS [vip_date]'
            . ' FROM ' . $table . ' ' . self::HINT_READ_NOLOCK . ' WHERE ' . $idCol . ' = ?';

        $row = $db->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return null;
        }

        return [
            'account_id' => (string)($row['account_id'] ?? $row['ACCOUNT_ID'] ?? $account),
            'vip_type' => (int)($row['vip_type'] ?? $row['VIP_TYPE'] ?? 0),
            'vip_date' => $row['vip_date'] ?? $row['VIP_DATE'] ?? null,
        ];
    }

    // =========================================================================
    // TIER 2: PESSIMISTIC ROW-LEVEL MUTATION TIER (WITH (ROWLOCK, UPDLOCK, HOLDLOCK))
    // =========================================================================

    /**
     * Execute an isolated, atomic, pessimistic mutation transaction with:
     * - Fast-fail lock timeout (`SET XACT_ABORT ON; SET LOCK_TIMEOUT <ms>;`)
     * - Deterministic lock order tracking (`CANONICAL_LOCK_ORDER`)
     * - Guaranteed rollback on any exception or CAS mismatch
     *
     * @template T
     * @param callable(\dB, self): T $mutation
     * @return T
     */
    public function runMutationTransaction(
        string $connection,
        callable $mutation,
        int $lockTimeoutMs = self::DEFAULT_LOCK_TIMEOUT_MS
    ) {
        $lockTimeoutMs = max(500, min(15000, $lockTimeoutMs));
        $db = $this->connections->get($connection);

        return $db->transaction(function (\dB $txDb) use ($mutation, $lockTimeoutMs) {
            $this->activeLockStack = [];
            $this->inManagedMutation = true;
            try {
                if (!empty($this->policy['emit_session_lock_timeout'])) {
                    $txDb->executeOrFail('SET XACT_ABORT ON; SET LOCK_TIMEOUT ' . $lockTimeoutMs . ';');
                }
                return $mutation($txDb, $this);
            } finally {
                $this->activeLockStack = [];
                $this->inManagedMutation = false;
            }
        });
    }

    /**
     * Record and enforce deterministic lock acquisition ordering inside a transaction.
     * Prevents AB-BA deadlocks across concurrent multi-table or multi-row operations.
     */
    public function assertLockOrder(string $domain, string $rowKey = ''): void
    {
        if (!isset(self::CANONICAL_LOCK_ORDER[$domain])) {
            throw new \InvalidArgumentException('Unknown concurrency lock domain: ' . $domain);
        }

        $rank = self::CANONICAL_LOCK_ORDER[$domain];
        $normalizedKey = strtolower(trim($rowKey));

        if (!empty($this->activeLockStack)) {
            $last = end($this->activeLockStack);
            if ($rank < $last['rank']) {
                throw new \LogicException(sprintf(
                    'Deadlock prevention violation: cannot acquire lock on domain "%s" (rank %d) after locking "%s" (rank %d).',
                    $domain,
                    $rank,
                    $last['domain'],
                    $last['rank']
                ));
            }
            if ($rank === $last['rank'] && $normalizedKey !== '' && $last['key'] !== '' && strcmp($normalizedKey, $last['key']) < 0) {
                throw new \LogicException(sprintf(
                    'Deadlock prevention violation: same-domain locks on "%s" must be acquired in ascending key order ("%s" requested after "%s").',
                    $domain,
                    $normalizedKey,
                    $last['key']
                ));
            }
        }

        $this->activeLockStack[] = [
            'domain' => $domain,
            'rank' => $rank,
            'key' => $normalizedKey,
        ];
    }

    /**
     * Inspect the locks acquired during the current transaction.
     *
     * @return array<int, array{domain: string, rank: int, key: string}>
     */
    public function activeLockStack(): array
    {
        return $this->activeLockStack;
    }

    /**
     * Acquire `WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` on `MEMB_STAT` inside an active transaction
     * and verify `ConnectStat = 0` via `OfflineProof::prove()`.
     *
     * @return array{account: string, verdict: string, proven_offline: bool}
     */
    public function lockAndVerifyOffline(\dB $txDb, string $account): array
    {
        if (!$txDb->inTransaction()) {
            throw new \LogicException('lockAndVerifyOffline() requires an active database transaction.');
        }

        $account = $this->normalizeIdentifier($account, 'account');
        $this->assertLockOrder('online_status', $account);

        $connName = $this->domainConnection('online_status', 'Me_MuOnline', '_TBL_MS_');
        $tableName = $this->domainTable('online_status', '_TBL_MS_', 'MEMB_STAT');
        $qualifiedTable = $this->connections->qualifiedTable($connName, $tableName, 'dbo');
        $idCol = $this->quote($this->domainColumn('online_status', 'account_id', '_CLMN_MS_MEMBID_', 'memb___id'));
        $statCol = $this->quote($this->domainColumn('online_status', 'connect_stat', '_CLMN_CONNSTAT_', 'ConnectStat'));

        $sql = 'SELECT TOP 2 ' . $statCol . ' AS [online] FROM ' . $qualifiedTable . ' ' . self::HINT_WRITE_ROWLOCK . ' WHERE ' . $idCol . ' = ?';
        $rows = $txDb->fetchAllOrFail($sql, [$account]);
        if (count($rows) > 1) {
            throw new \DomainException('Ambiguous online status rows for account; write blocked.');
        }

        $onlineVal = count($rows) === 1 ? ($rows[0]['online'] ?? $rows[0]['ONLINE'] ?? null) : null;
        $verdict = OfflineProof::prove([
            'status_records' => count($rows),
            'online' => $onlineVal,
        ], 0);

        if ($verdict !== OfflineProof::PROVEN_OFFLINE) {
            throw new \DomainException(sprintf(
                'Account "%s" is not proven offline (%s); asset mutation rejected.',
                $account,
                $verdict
            ));
        }

        return [
            'account' => $account,
            'verdict' => $verdict,
            'proven_offline' => true,
        ];
    }

    /**
     * Atomically mutate a virtual currency or coin balance using Tier 2 pessimistic row-level
     * locking (`WITH (ROWLOCK, UPDLOCK, HOLDLOCK)`), offline verification, and CAS guard.
     *
     * @return array{account: string, currency: string, previous_balance: int, delta: int, new_balance: int}
     */
    public function mutateCurrencyPessimistic(
        string $account,
        string $currency,
        int $delta,
        ?string $character = null
    ): array {
        $account = $this->normalizeIdentifier($account, 'account');
        $descriptor = CurrencyMap::descriptor($currency, $this->mapping);
        if ($descriptor === null) {
            throw new \DomainException('Unsupported or unmapped currency code: ' . $currency);
        }

        $targetId = ($descriptor['scope'] === 'character')
            ? $this->normalizeIdentifier((string)$character, 'character')
            : $account;

        $connName = $descriptor['connection'];
        $qualifiedTable = $this->connections->qualifiedTable($connName, $descriptor['table'], $descriptor['schema'] ?? 'dbo');
        $idCol = $this->quote($descriptor['identifier_column']);
        $valCol = $this->quote($descriptor['value_column']);

        return $this->runMutationTransaction($connName, function (\dB $txDb, self $engine) use (
            $account,
            $currency,
            $delta,
            $targetId,
            $qualifiedTable,
            $idCol,
            $valCol
        ): array {
            $engine->lockAndVerifyOffline($txDb, $account);
            $engine->assertLockOrder('currency', $currency . ':' . $targetId);

            $lockSql = 'SELECT TOP 2 ' . $valCol . ' AS [balance] FROM ' . $qualifiedTable . ' ' . self::HINT_WRITE_ROWLOCK . ' WHERE ' . $idCol . ' = ?';
            $rows = $txDb->fetchAllOrFail($lockSql, [$targetId]);
            if (count($rows) !== 1) {
                throw new \DomainException('Currency ledger row is missing or ambiguous for target: ' . $targetId);
            }

            $rawBalance = $rows[0]['balance'] ?? $rows[0]['BALANCE'] ?? null;
            if (!is_int($rawBalance) && !(is_string($rawBalance) && preg_match('/^-?\d+$/D', $rawBalance))) {
                throw new \RuntimeException('Non-numeric currency balance encountered.');
            }
            $currentBalance = (int)$rawBalance;

            if ($delta === 0) {
                return [
                    'account' => $account,
                    'currency' => $currency,
                    'previous_balance' => $currentBalance,
                    'delta' => 0,
                    'new_balance' => $currentBalance,
                ];
            }

            $newBalance = $currentBalance + $delta;
            if ($newBalance < 0) {
                throw new \DomainException(sprintf(
                    'Insufficient "%s" balance: required %d, available %d.',
                    $currency,
                    abs($delta),
                    $currentBalance
                ));
            }
            if ($newBalance > self::MAX_CURRENCY_BALANCE) {
                throw new \DomainException(sprintf(
                    'Currency "%s" balance would exceed maximum safe limit (%d).',
                    $currency,
                    self::MAX_CURRENCY_BALANCE
                ));
            }

            $updateSql = 'UPDATE ' . $qualifiedTable
                . ' SET ' . $valCol . ' = ? WHERE ' . $idCol . ' = ? AND ' . $valCol . ' = ?';
            $params = [$newBalance, $targetId, $currentBalance];
            if ($delta < 0) {
                $updateSql .= ' AND ' . $valCol . ' >= ?';
                $params[] = abs($delta);
            }

            $affected = $txDb->executeOrFail($updateSql, $params);
            if ($affected !== 1) {
                throw new \RuntimeException('Concurrent currency modification detected (CAS mismatch); transaction rolled back.');
            }

            return [
                'account' => $account,
                'currency' => $currency,
                'previous_balance' => $currentBalance,
                'delta' => $delta,
                'new_balance' => $newBalance,
            ];
        });
    }

    /**
     * Atomically mutate VIP subscription tier and expiration date using Tier 2 pessimistic
     * row-level locking (`WITH (ROWLOCK, UPDLOCK, HOLDLOCK)`), offline verification, and CAS.
     *
     * @return array{account: string, vip_type: int, previous_expiry: int, new_expiry: int}
     */
    public function mutateVipSubscriptionPessimistic(
        string $account,
        int $vipType,
        int $durationSeconds,
        ?int $nowTimestamp = null
    ): array {
        if ($vipType < 0 || $durationSeconds <= 0) {
            throw new \InvalidArgumentException('VIP type must be non-negative and durationSeconds must be positive.');
        }

        $account = $this->normalizeIdentifier($account, 'account');
        $now = $nowTimestamp ?? time();
        $connName = $this->domainConnection('vip', 'Me_MuOnline', '_TBL_VIP_');
        $tableName = $this->domainTable('vip', '_TBL_VIP_', 'T_VIPList');
        $qualifiedTable = $this->connections->qualifiedTable($connName, $tableName, 'dbo');
        $idCol = $this->quote($this->domainColumn('vip', 'account_id', '_CLMN_VIP_ID_', 'AccountID'));
        $typeCol = $this->quote($this->domainColumn('vip', 'vip_type', '_CLMN_VIP_TYPE_', 'Type'));
        $dateCol = $this->quote($this->domainColumn('vip', 'vip_date', '_CLMN_VIP_DATE_', 'Date'));

        return $this->runMutationTransaction($connName, function (\dB $txDb, self $engine) use (
            $account,
            $vipType,
            $durationSeconds,
            $now,
            $qualifiedTable,
            $idCol,
            $typeCol,
            $dateCol
        ): array {
            $engine->lockAndVerifyOffline($txDb, $account);
            $engine->assertLockOrder('vip', $account);

            $lockSql = 'SELECT TOP 2 ' . $typeCol . ' AS [vip_type], ' . $dateCol . ' AS [vip_date]'
                . ' FROM ' . $qualifiedTable . ' ' . self::HINT_WRITE_ROWLOCK . ' WHERE ' . $idCol . ' = ?';
            $rows = $txDb->fetchAllOrFail($lockSql, [$account]);
            if (count($rows) > 1) {
                throw new \DomainException('Ambiguous VIP subscription rows for account: ' . $account);
            }

            if (count($rows) === 0) {
                $newExpiry = $now + $durationSeconds;
                $insertSql = 'INSERT INTO ' . $qualifiedTable . ' (' . $idCol . ', ' . $typeCol . ', ' . $dateCol . ') VALUES (?, ?, ?)';
                $txDb->executeOrFail($insertSql, [$account, $vipType, $newExpiry]);
                return [
                    'account' => $account,
                    'vip_type' => $vipType,
                    'previous_expiry' => 0,
                    'new_expiry' => $newExpiry,
                ];
            }

            $oldType = (int)($rows[0]['vip_type'] ?? $rows[0]['VIP_TYPE'] ?? 0);
            $rawDate = $rows[0]['vip_date'] ?? $rows[0]['VIP_DATE'] ?? 0;
            $oldExpiry = is_numeric($rawDate) ? (int)$rawDate : (int)strtotime((string)$rawDate);
            $baseTime = ($oldType === $vipType && $oldExpiry > $now) ? $oldExpiry : $now;
            $newExpiry = $baseTime + $durationSeconds;

            $updateSql = 'UPDATE ' . $qualifiedTable
                . ' SET ' . $typeCol . ' = ?, ' . $dateCol . ' = ?'
                . ' WHERE ' . $idCol . ' = ? AND ' . $typeCol . ' = ? AND ' . $dateCol . ' = ?';
            $affected = $txDb->executeOrFail($updateSql, [$vipType, $newExpiry, $account, $oldType, $rawDate]);
            if ($affected !== 1) {
                throw new \RuntimeException('Concurrent VIP subscription modification detected (CAS mismatch); transaction rolled back.');
            }

            return [
                'account' => $account,
                'vip_type' => $vipType,
                'previous_expiry' => $oldExpiry,
                'new_expiry' => $newExpiry,
            ];
        });
    }

    /**
     * Atomically mutate a binary item container (`warehouse`, `ExtWarehouse`, or `Character.Inventory`)
     * using Tier 2 pessimistic row-level locking (`WITH (ROWLOCK, UPDLOCK, HOLDLOCK)`),
     * offline enforcement, byte-length validation, and Compare-And-Swap (`CONVERT(varbinary(max), ?, 2)`).
     *
     * @param callable(string, array<string, mixed>): string $blobMutator Receives `($currentBinary, $rowMeta)` and returns `$newBinary`
     * @return array{account: string, container: string, identifier: string, old_sha256: string, new_sha256: string, byte_length: int}
     */
    public function mutateContainerBlobPessimistic(
        string $account,
        string $containerType,
        callable $blobMutator,
        ?string $character = null,
        int $vaultId = 0
    ): array {
        $account = $this->normalizeIdentifier($account, 'account');
        $spec = $this->resolveContainerSpec($account, $containerType, $character, $vaultId);
        $connName = $spec['connection'];

        return $this->runMutationTransaction($connName, function (\dB $txDb, self $engine) use (
            $account,
            $spec,
            $blobMutator
        ): array {
            $engine->lockAndVerifyOffline($txDb, $account);
            $lockedRow = $engine->lockContainerRow($txDb, $account, $spec);

            $oldBinary = $lockedRow['binary'];
            $newBinary = $blobMutator($oldBinary, $lockedRow);

            if (!is_string($newBinary) || strlen($newBinary) !== strlen($oldBinary)) {
                throw new \DomainException(sprintf(
                    'Byte/Hex integrity violation: mutated container blob length (%d bytes) does not match expected container length (%d bytes).',
                    is_string($newBinary) ? strlen($newBinary) : -1,
                    strlen($oldBinary)
                ));
            }

            if ($newBinary !== $oldBinary) {
                $engine->executeContainerCasUpdate($txDb, $spec, $oldBinary, $newBinary);
            }

            return [
                'account' => $account,
                'container' => $spec['domain'],
                'identifier' => (string)$spec['identifier_value'],
                'old_sha256' => hash('sha256', $oldBinary),
                'new_sha256' => hash('sha256', $newBinary),
                'byte_length' => strlen($newBinary),
            ];
        });
    }

    /**
     * Execute an atomic, deadlock-free multi-table WebShop / Item Market purchase:
     * 1. Locks `MEMB_STAT WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` and proves offline state.
     * 2. Locks `CashShopData` / `MEMB_INFO WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` and verifies balance >= price.
     * 3. Locks `warehouse` / `Character WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` and loads binary blob.
     * 4. Deducts currency with CAS AND writes updated item container binary with CAS in one transaction.
     *
     * @param callable(string, array<string, mixed>): string $itemPlacer Receives `($currentBinary, $rowMeta)` and returns `$newBinary`
     * @return array<string, mixed>
     */
    public function executeAtomicPurchase(
        string $account,
        string $currency,
        int $price,
        string $targetContainerType,
        callable $itemPlacer,
        ?string $character = null,
        int $vaultId = 0
    ): array {
        if ($price < 0) {
            throw new \InvalidArgumentException('Purchase price cannot be negative.');
        }

        $account = $this->normalizeIdentifier($account, 'account');
        $currDesc = CurrencyMap::descriptor($currency, $this->mapping);
        if ($currDesc === null) {
            throw new \DomainException('Unsupported currency for atomic purchase: ' . $currency);
        }

        $spec = $this->resolveContainerSpec($account, $targetContainerType, $character, $vaultId);
        $connName = $spec['connection'];

        $currTable = $this->connections->qualifiedTable($currDesc['connection'], $currDesc['table'], $currDesc['schema'] ?? 'dbo');
        $currIdCol = $this->quote($currDesc['identifier_column']);
        $currValCol = $this->quote($currDesc['value_column']);
        $currTargetId = ($currDesc['scope'] === 'character')
            ? $this->normalizeIdentifier((string)$character, 'character')
            : $account;

        return $this->runMutationTransaction($connName, function (\dB $txDb, self $engine) use (
            $account,
            $currency,
            $price,
            $currTable,
            $currIdCol,
            $currValCol,
            $currTargetId,
            $spec,
            $itemPlacer
        ): array {
            // Step 1: Lock online_status (rank 10)
            $engine->lockAndVerifyOffline($txDb, $account);

            // Step 2: Lock currency row (rank 40)
            $engine->assertLockOrder('currency', $currency . ':' . $currTargetId);
            $currSql = 'SELECT TOP 2 ' . $currValCol . ' AS [balance] FROM ' . $currTable . ' ' . self::HINT_WRITE_ROWLOCK . ' WHERE ' . $currIdCol . ' = ?';
            $currRows = $txDb->fetchAllOrFail($currSql, [$currTargetId]);
            if (count($currRows) !== 1) {
                throw new \DomainException('Currency ledger row is missing or ambiguous.');
            }
            $oldBalance = (int)($currRows[0]['balance'] ?? $currRows[0]['BALANCE'] ?? 0);
            if ($oldBalance < $price) {
                throw new \DomainException(sprintf(
                    'Insufficient "%s" balance for purchase: required %d, available %d.',
                    $currency,
                    $price,
                    $oldBalance
                ));
            }
            $newBalance = $oldBalance - $price;

            // Step 3: Lock target storage container row (rank 50/60/70)
            $lockedContainer = $engine->lockContainerRow($txDb, $account, $spec);
            $oldBinary = $lockedContainer['binary'];
            $newBinary = $itemPlacer($oldBinary, $lockedContainer);

            if (!is_string($newBinary) || strlen($newBinary) !== strlen($oldBinary)) {
                throw new \DomainException('Mutated container binary length mismatch during purchase.');
            }

            // Step 4: Execute currency CAS update + container binary CAS update
            if ($price > 0) {
                $updateCurrSql = 'UPDATE ' . $currTable
                    . ' SET ' . $currValCol . ' = ? WHERE ' . $currIdCol . ' = ? AND ' . $currValCol . ' = ? AND ' . $currValCol . ' >= ?';
                $currAffected = $txDb->executeOrFail($updateCurrSql, [$newBalance, $currTargetId, $oldBalance, $price]);
                if ($currAffected !== 1) {
                    throw new \RuntimeException('Concurrent currency balance change detected during purchase; rolled back.');
                }
            }

            $engine->executeContainerCasUpdate($txDb, $spec, $oldBinary, $newBinary);

            return [
                'purchased' => true,
                'account' => $account,
                'currency' => $currency,
                'price' => $price,
                'previous_balance' => $oldBalance,
                'new_balance' => $newBalance,
                'container' => $spec['domain'],
                'identifier' => (string)$spec['identifier_value'],
                'new_sha256' => hash('sha256', $newBinary),
            ];
        });
    }

    // =========================================================================
    // INDEX & LOCK-ESCALATION GUARD (ROWLOCK -> TABLOCK PREVENTION)
    // =========================================================================

    /**
     * Return the required index specifications for all operational tables so
     * `WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` performs an Index Seek rather than
     * escalating to a table scan / full table lock.
     *
     * @return array<int, array{domain: string, table: string, index_name: string, columns: array<int, string>, unique: bool, reason: string}>
     */
    public function requiredIndexes(): array
    {
        $membInfo = $this->domainTable('account', '_TBL_MI_', 'MEMB_INFO');
        $membIdCol = $this->domainColumn('account', 'username', '_CLMN_USERNM_', 'memb___id');

        $membStat = $this->domainTable('online_status', '_TBL_MS_', 'MEMB_STAT');
        $statIdCol = $this->domainColumn('online_status', 'account_id', '_CLMN_MS_MEMBID_', 'memb___id');

        $charTable = $this->domainTable('character', '_TBL_CHR_', 'Character');
        $charNameCol = $this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name');
        $charAccCol = $this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID');

        $whTable = $this->domainTable('warehouse', '_TBL_WH_', 'warehouse');
        $whAccCol = $this->domainColumn('warehouse', 'account_id', '_CLMN_WH_ACCID_', 'AccountID');

        $extWhTable = $this->domainTable('ext_warehouse', '_TBL_EXTWH_', 'ExtWarehouse');
        $extWhAccCol = $this->domainColumn('ext_warehouse', 'account_id', null, 'AccountID');
        $extWhNumCol = $this->domainColumn('ext_warehouse', 'vault_number', null, 'Number');

        return [
            [
                'domain' => 'online_status',
                'table' => $membStat,
                'index_name' => 'IX_OmniDragon_' . $membStat . '_' . $statIdCol,
                'columns' => [$statIdCol],
                'unique' => true,
                'reason' => 'Prevents ROWLOCK escalation on MEMB_STAT during transaction-scoped offline verification.',
            ],
            [
                'domain' => 'account',
                'table' => $membInfo,
                'index_name' => 'IX_OmniDragon_' . $membInfo . '_' . $membIdCol,
                'columns' => [$membIdCol],
                'unique' => true,
                'reason' => 'Prevents ROWLOCK escalation on MEMB_INFO during account credit/VIP updates.',
            ],
            [
                'domain' => 'warehouse',
                'table' => $whTable,
                'index_name' => 'IX_OmniDragon_' . $whTable . '_' . $whAccCol,
                'columns' => [$whAccCol],
                'unique' => true,
                'reason' => 'Ensures single-row index seek when locking primary account vault blobs.',
            ],
            [
                'domain' => 'ext_warehouse',
                'table' => $extWhTable,
                'index_name' => 'IX_OmniDragon_' . $extWhTable . '_' . $extWhAccCol . '_' . $extWhNumCol,
                'columns' => [$extWhAccCol, $extWhNumCol],
                'unique' => true,
                'reason' => 'Ensures composite index seek on (AccountID, VaultNumber) for Extended Warehouse locks.',
            ],
            [
                'domain' => 'character',
                'table' => $charTable,
                'index_name' => 'IX_OmniDragon_' . $charTable . '_' . $charNameCol,
                'columns' => [$charNameCol],
                'unique' => true,
                'reason' => 'Ensures single-row index seek when locking Character.Inventory and stats by character name.',
            ],
            [
                'domain' => 'character',
                'table' => $charTable,
                'index_name' => 'IX_OmniDragon_' . $charTable . '_' . $charAccCol,
                'columns' => [$charAccCol],
                'unique' => false,
                'reason' => 'Prevents full Character table scans on AccountID lookups in UserCP and Armory.',
            ],
        ];
    }

    /**
     * Generate idempotent T-SQL DDL statements to ensure all concurrency-critical
     * indexes exist on the target SQL Server database.
     *
     * @return array<int, string>
     */
    public function generateIndexCreationSql(): array
    {
        $statements = [];
        foreach ($this->requiredIndexes() as $spec) {
            $table = $spec['table'];
            $indexName = $spec['index_name'];
            $quotedTable = $this->quote($table);
            $quotedIndex = $this->quote($indexName);
            $quotedCols = implode(', ', array_map([$this, 'quote'], $spec['columns']));
            $uniqueKeyword = $spec['unique'] ? 'UNIQUE ' : '';

            $statements[] = sprintf(
                "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(N'dbo.%s') AND name = N'%s') CREATE %sNONCLUSTERED INDEX %s ON dbo.%s (%s);",
                $table,
                $indexName,
                $uniqueKeyword,
                $quotedIndex,
                $quotedTable,
                $quotedCols
            );
        }

        return $statements;
    }

    /**
     * Static SQL Concurrency & Lock-Escalation Auditor.
     * Inspects a SQL query for:
     * - Unhinted SELECT queries (missing `WITH (NOLOCK)` in Tier 1 or `WITH (ROWLOCK, UPDLOCK...)` in Tier 2)
     * - Non-SARGable WHERE predicates (`LOWER(col)`, `UPPER(col)`, `LTRIM(col)`, `RTRIM(col)`) that bypass indexes and trigger table locks
     * - Unbounded locking SELECTs without `WHERE` clauses
     *
     * @return array{safe: bool, tier: string, warnings: array<int, string>}
     */
    public function auditQuerySafety(string $sql): array
    {
        $warnings = [];
        $trimmed = trim($sql);
        $tier = 'unknown';

        if (stripos($trimmed, 'SELECT ') === 0) {
            $hasNoLock = preg_match('/\bWITH\s*\(\s*NOLOCK\s*\)/i', $trimmed) === 1;
            $hasRowUpdLock = preg_match('/\bWITH\s*\([^)]*\bROWLOCK\b[^)]*\)/i', $trimmed) === 1
                && preg_match('/\bWITH\s*\([^)]*\bUPDLOCK\b[^)]*\)/i', $trimmed) === 1;

            if ($hasNoLock) {
                $tier = 'tier1_read_nolock';
            } elseif ($hasRowUpdLock) {
                $tier = 'tier2_write_rowlock';
                if (stripos($trimmed, ' WHERE ') === false) {
                    $warnings[] = 'Lock escalation hazard: SELECT WITH (ROWLOCK, UPDLOCK) has no WHERE clause and will lock the entire table.';
                }
            } else {
                $tier = 'unhinted_select';
                $warnings[] = 'Missing concurrency hint: SELECT query must specify WITH (NOLOCK) for Tier 1 reads or WITH (ROWLOCK, UPDLOCK, HOLDLOCK) for Tier 2 locking reads.';
            }
        } elseif (preg_match('/^(?:UPDATE|DELETE|INSERT)\b/i', $trimmed) === 1) {
            $tier = 'tier2_dml';
            if (preg_match('/^(?:UPDATE|DELETE)\b/i', $trimmed) === 1 && stripos($trimmed, ' WHERE ') === false) {
                $warnings[] = 'Catastrophic lock/mutation hazard: UPDATE or DELETE statement has no WHERE clause.';
            }
        }

        if (preg_match('/\bWHERE\b.*?\b(?:LOWER|UPPER|LTRIM|RTRIM|SUBSTRING|CAST|CONVERT)\s*\(\s*\[?[A-Za-z0-9_]+\]?\s*\)\s*=/is', $trimmed) === 1) {
            $warnings[] = 'Index bypass hazard: non-SARGable function wrapping column in WHERE clause forces a table scan and escalates ROWLOCK to a table lock.';
        }

        return [
            'safe' => $warnings === [],
            'tier' => $tier,
            'warnings' => $warnings,
        ];
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================

    /**
     * Acquire `WITH (ROWLOCK, UPDLOCK, HOLDLOCK)` on a storage container row and return its binary & metadata.
     *
     * @param array<string, mixed> $spec
     * @return array{binary: string, money: int, locked: bool, account_id: string, identifier: string}
     */
    private function lockContainerRow(\dB $txDb, string $account, array $spec): array
    {
        $domain = (string)$spec['domain'];
        $this->assertLockOrder($domain, $account . ':' . $spec['identifier_value'] . ':' . ($spec['vault_id'] ?? 0));

        $qualifiedTable = $this->connections->qualifiedTable($spec['connection'], $spec['table'], 'dbo');
        $idCol = $this->quote($spec['identifier_column']);
        $accCol = $this->quote($spec['account_column']);
        $binCol = $this->quote($spec['binary_column']);
        $moneySelect = $spec['money_column'] !== null ? ($this->quote($spec['money_column']) . ' AS [money]') : '0 AS [money]';
        $lockSelect = $spec['lock_column'] !== null ? ($this->quote($spec['lock_column']) . ' AS [vault_pw]') : '0 AS [vault_pw]';

        $where = $idCol . ' = ?';
        $params = [$spec['identifier_value']];
        if ($spec['identifier_column'] !== $spec['account_column']) {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $account;
        }
        if ($spec['vault_column'] !== null) {
            $where .= ' AND ' . $this->quote($spec['vault_column']) . ' = ?';
            $params[] = (int)$spec['vault_id'];
        }

        $sql = 'SELECT TOP 2 ' . $idCol . ' AS [id_val], ' . $accCol . ' AS [account_id], '
            . 'CONVERT(varchar(max), ' . $binCol . ', 2) AS [hex_blob], '
            . $moneySelect . ', ' . $lockSelect
            . ' FROM ' . $qualifiedTable . ' ' . self::HINT_WRITE_ROWLOCK . ' WHERE ' . $where;

        $rows = $txDb->fetchAllOrFail($sql, $params);
        if (count($rows) !== 1) {
            throw new \DomainException('Storage container row is missing or ambiguous for locked mutation.');
        }

        $row = $rows[0];
        $pw = $row['vault_pw'] ?? $row['VAULT_PW'] ?? 0;
        if (!in_array($pw, [0, '0', null], true)) {
            throw new \DomainException('Storage container is protected by an active vault password lock.');
        }

        $hex = trim((string)($row['hex_blob'] ?? $row['HEX_BLOB'] ?? ''));
        if (stripos($hex, '0x') === 0) {
            $hex = substr($hex, 2);
        }
        if ($hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            throw new \DomainException('Storage payload is empty or invalid hexadecimal.');
        }
        $binary = (string)hex2bin($hex);

        return [
            'binary' => $binary,
            'money' => (int)($row['money'] ?? $row['MONEY'] ?? 0),
            'locked' => false,
            'account_id' => trim((string)($row['account_id'] ?? $row['ACCOUNT_ID'] ?? $account)),
            'identifier' => trim((string)($row['id_val'] ?? $row['ID_VAL'] ?? $spec['identifier_value'])),
        ];
    }

    /**
     * Execute Compare-And-Swap binary UPDATE on a locked container row.
     *
     * @param array<string, mixed> $spec
     */
    private function executeContainerCasUpdate(\dB $txDb, array $spec, string $expectedOldBinary, string $newBinary): void
    {
        $qualifiedTable = $this->connections->qualifiedTable($spec['connection'], $spec['table'], 'dbo');
        $idCol = $this->quote($spec['identifier_column']);
        $accCol = $this->quote($spec['account_column']);
        $binCol = $this->quote($spec['binary_column']);

        $newHex = strtoupper(bin2hex($newBinary));
        $oldHex = strtoupper(bin2hex($expectedOldBinary));

        $where = $idCol . ' = ?';
        $params = [$newHex, $spec['identifier_value']];

        if ($spec['identifier_column'] !== $spec['account_column']) {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $spec['account'];
        }
        if ($spec['vault_column'] !== null) {
            $where .= ' AND ' . $this->quote($spec['vault_column']) . ' = ?';
            $params[] = (int)$spec['vault_id'];
        }

        $where .= ' AND ' . $binCol . ' = CONVERT(varbinary(max), ?, 2)';
        $params[] = $oldHex;
        if ($spec['lock_column'] !== null) {
            $where .= ' AND ' . $this->quote($spec['lock_column']) . ' = 0';
        }

        $sql = 'UPDATE ' . $qualifiedTable . ' SET ' . $binCol . ' = CONVERT(varbinary(max), ?, 2) WHERE ' . $where;
        $affected = $txDb->executeOrFail($sql, $params);
        if ($affected !== 1) {
            throw new \RuntimeException('Concurrent storage modification detected (CAS mismatch); transaction rolled back.');
        }
    }

    /**
     * Resolve container table and column identifiers from active universal mapping.
     *
     * @return array<string, mixed>
     */
    private function resolveContainerSpec(string $account, string $containerType, ?string $character, int $vaultId): array
    {
        $type = strtolower(trim($containerType));
        if ($type === 'character' || $type === 'inventory' || $type === 'equipment') {
            $charName = $this->normalizeIdentifier((string)$character, 'character');
            return [
                'domain' => 'character',
                'connection' => $this->domainConnection('character', 'MuOnline', '_TBL_CHR_'),
                'table' => $this->domainTable('character', '_TBL_CHR_', 'Character'),
                'identifier_column' => $this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'),
                'identifier_value' => $charName,
                'account_column' => $this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'),
                'account' => $account,
                'binary_column' => $this->domainColumn('character', 'inventory', '_CLMN_CHR_INV_', 'Inventory'),
                'money_column' => $this->tryDomainColumn('character', 'zen', '_CLMN_CHR_ZEN_'),
                'lock_column' => null,
                'vault_column' => null,
                'vault_id' => 0,
            ];
        }

        if ($type === 'ext_warehouse') {
            return [
                'domain' => 'ext_warehouse',
                'connection' => $this->domainConnection('ext_warehouse', 'MuOnline', '_TBL_EXTWH_'),
                'table' => $this->domainTable('ext_warehouse', '_TBL_EXTWH_', 'ExtWarehouse'),
                'identifier_column' => $this->domainColumn('ext_warehouse', 'account_id', null, 'AccountID'),
                'identifier_value' => $account,
                'account_column' => $this->domainColumn('ext_warehouse', 'account_id', null, 'AccountID'),
                'account' => $account,
                'binary_column' => $this->domainColumn('ext_warehouse', 'items', null, 'Items'),
                'money_column' => $this->tryDomainColumn('ext_warehouse', 'money', null),
                'lock_column' => null,
                'vault_column' => $this->domainColumn('ext_warehouse', 'vault_number', null, 'Number'),
                'vault_id' => max(1, $vaultId),
            ];
        }

        return [
            'domain' => 'warehouse',
            'connection' => $this->domainConnection('warehouse', 'MuOnline', '_TBL_WH_'),
            'table' => $this->domainTable('warehouse', '_TBL_WH_', 'warehouse'),
            'identifier_column' => $this->domainColumn('warehouse', 'account_id', '_CLMN_WH_ACCID_', 'AccountID'),
            'identifier_value' => $account,
            'account_column' => $this->domainColumn('warehouse', 'account_id', '_CLMN_WH_ACCID_', 'AccountID'),
            'account' => $account,
            'binary_column' => $this->domainColumn('warehouse', 'items', '_CLMN_WH_ITEMS_', 'Items'),
            'money_column' => $this->tryDomainColumn('warehouse', 'money', '_CLMN_WH_MONEY_'),
            'lock_column' => $this->tryDomainColumn('warehouse', 'password', '_CLMN_WH_PASS_'),
            'vault_column' => null,
            'vault_id' => 0,
        ];
    }

    private function normalizeIdentifier(string $value, string $label): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 50 || preg_match('/[\x00-\x1f\x7f]/', $trimmed) === 1) {
            throw new \InvalidArgumentException('Invalid ' . $label . ' identifier.');
        }
        return $trimmed;
    }

    private function domainConnection(string $domain, string $fallback, ?string $tableConstant = null): string
    {
        if ($tableConstant !== null) {
            $draftConn = PublishedAuthority::connections()[$tableConstant] ?? null;
            if (is_string($draftConn) && $draftConn !== '') {
                return $draftConn;
            }
        }
        $conn = $this->mapping['domains'][$domain]['connection'] ?? null;
        if (is_string($conn) && in_array($conn, ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'], true)) {
            return $conn;
        }
        return $fallback;
    }

    private function domainTable(string $domain, ?string $constant, string $fallback): string
    {
        if ($constant !== null) {
            $draft = PublishedAuthority::mapping($constant);
            if ($draft !== null) {
                return $draft;
            }
        }
        $mapped = $this->mapping['domains'][$domain]['table'] ?? null;
        if (is_string($mapped) && $mapped !== '') {
            return $mapped;
        }
        if ($constant !== null && isset($this->mapping['constants'][$constant])) {
            return (string)$this->mapping['constants'][$constant];
        }
        if ($constant !== null && defined($constant)) {
            return (string)constant($constant);
        }
        return $fallback;
    }

    private function domainColumn(string $domain, string $role, ?string $constant, string $fallback): string
    {
        $col = $this->tryDomainColumn($domain, $role, $constant);
        return $col !== null ? $col : $fallback;
    }

    private function tryDomainColumn(string $domain, string $role, ?string $constant): ?string
    {
        if ($constant !== null) {
            $draft = PublishedAuthority::mapping($constant);
            if ($draft !== null) {
                return $draft;
            }
        }
        if (isset($this->mapping['domains'][$domain])) {
            $colInfo = $this->mapping['domains'][$domain]['columns'][$role] ?? null;
            if (is_array($colInfo) && ($colInfo['status'] ?? '') === 'matched' && is_string($colInfo['column'] ?? null) && $colInfo['column'] !== '') {
                return $colInfo['column'];
            }
            return null;
        }
        if ($constant !== null && isset($this->mapping['constants'][$constant])) {
            return (string)$this->mapping['constants'][$constant];
        }
        if ($constant !== null && defined($constant)) {
            return (string)constant($constant);
        }
        return null;
    }

    private function quote(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) {
            throw new \DomainException('Invalid SQL identifier in TwoTierConcurrencyEngine: ' . $identifier);
        }
        return '[' . $identifier . ']';
    }
}

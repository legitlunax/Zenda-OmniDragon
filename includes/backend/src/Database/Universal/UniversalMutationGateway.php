<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Omniversal\Accounts\OfflineProof;

/** SDK writes own one SQL session/transaction; no distributed-commit approximation. */
final class UniversalMutationGateway
{
    /**
     * The domains and columns the offline proof addresses.
     *
     * The proof and the write it authorizes must describe the same schema,
     * so the proof's identifiers belong to the same operation as the
     * write's.
     */
    private const OFFLINE_NEEDS = [
        'account' => ['domain' => 'account', 'roles' => ['username']],
        'status' => ['domain' => 'online_status', 'roles' => ['account_id', 'connect_stat']],
    ];

    private ConnectionProvider $connections;
    private array $mapping;
    private array $policy;

    public function __construct(ConnectionProvider $connections, array $mapping, array $policy = [])
    {
        $this->connections = $connections;
        $this->mapping = $mapping;
        $this->policy = $policy;
    }

    /** Preflight only: every write must repeat this authorization in its own transaction. */
    public function assertOffline(string $account): void
    {
        $this->identity($account);
        $ids = $this->identifiers($this->offlineNeeds());
        $this->connections->get('MuOnline')->transaction(function(\dB $db) use ($account, $ids): void {
            $this->verifyOffline($db, $account, $ids);
        });
    }

    /** Own one session for storage work; never reuse a preflight as authorization. */
    public function storageTransaction(string $account, callable $operation)
    {
        $this->identity($account);
        $ids = $this->identifiers($this->offlineNeeds());
        return $this->connections->get('MuOnline')->transaction(function(\dB $db) use ($account, $operation, $ids) {
            $this->verifyOffline($db, $account, $ids);
            return $operation($db);
        });
    }

    public function adjustCurrency(string $account, string $currency, int $delta, ?string $character = null): int
    {
        $this->identity($account);
        $code = strtolower(trim($currency));
        // Vault numbering/inline vault selection needs its own reviewed storage contract.
        if ($code === 'warehouse_zen') throw new \DomainException('Use a reviewed warehouse money gateway for vault mutations.');
        $descriptor = CurrencyMap::descriptor($code, $this->mapping);
        if ($descriptor === null) throw new \DomainException('Currency is not mapped for safe SDK mutation.');
        if (!in_array($descriptor['scope'] ?? null, ['character', 'account'], true)) throw new \DomainException('Unsupported currency ownership scope.');
        if ($delta === PHP_INT_MIN) throw new \InvalidArgumentException('Currency delta is out of range.');
        $target = $account;
        $ownerColumn = null;
        $needs = $this->offlineNeeds();
        if ($descriptor['scope'] === 'character') {
            $this->identity((string)$character);
            $needs['balance'] = ['domain' => 'character', 'roles' => ['name', 'account_id']];
            $ids = $this->identifiers($needs);
            $balance = $ids['balance'];
            if (($descriptor['table'] ?? null) !== $balance['table']
                || ($descriptor['connection'] ?? null) !== $balance['connection']
                || ($descriptor['identifier_column'] ?? null) !== $balance['columns']['name']) {
                throw new \DomainException('Character currency has no reviewed ownership mapping.');
            }
            $ownerColumn = $balance['columns']['account_id'];
            $target = (string)$character;
        } else {
            $owner = $this->currencyOwner($code, $descriptor);
            $needs['balance'] = ['domain' => $owner['domain'], 'roles' => [$owner['role']]];
            $ids = $this->identifiers($needs);
            $balance = $ids['balance'];
            if (($descriptor['table'] ?? null) !== $balance['table']
                || ($descriptor['connection'] ?? null) !== $balance['connection']
                || ($descriptor['identifier_column'] ?? null) !== $balance['columns'][$owner['role']]) {
                throw new \DomainException('Account currency has no reviewed username ownership mapping.');
            }
        }
        $table = $this->table($balance);
        $key = $this->quote((string)($descriptor['identifier_column'] ?? ''));
        $value = $this->quote((string)($descriptor['value_column'] ?? ''));
        $where = $key . ' = ?';
        $params = [$target];
        if ($ownerColumn !== null) {
            $where .= ' AND ' . $this->quote($ownerColumn) . ' = ?';
            $params[] = $account;
        }
        $db = $this->connections->get((string)$balance['connection']);
        return $db->transaction(function(\dB $db) use ($account, $table, $where, $params, $value, $delta, $ids): int {
            $this->verifyOffline($db, $account, $ids);
            $rows = $db->fetchAllOrFail('SELECT TOP 2 ' . $value . ' AS balance FROM ' . $table . ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK) WHERE ' . $where, $params);
            if (count($rows) !== 1) throw new \DomainException('Currency ownership is missing or ambiguous.');
            $raw = $rows[0]['balance'] ?? null;
            if ((!is_int($raw) && !is_string($raw)) || !preg_match('/^[0-9]+$/D', (string)$raw)) throw new \DomainException('Currency balance is invalid.');
            $balance = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($balance === false || ($delta > 0 && $balance > PHP_INT_MAX - $delta) || ($delta < 0 && $balance < -$delta)) throw new \DomainException('Currency balance is outside allowed bounds.');
            $next = $balance + $delta;
            if ($delta !== 0) {
                $affected = $db->executeOrFail('UPDATE ' . $table . ' SET ' . $value . ' = ? WHERE ' . $where . ' AND ' . $value . ' = ?', array_merge([$next], $params, [$balance]));
                if ($affected !== 1) throw new \DomainException('Concurrent or ambiguous currency mutation.');
            }
            return $next;
        });
    }

    /** Absolute stat assignments; callers still own gameplay rules and pricing. */
    public function updateCharacterStats(string $account, string $character, array $values): bool
    {
        $this->identity($account);
        $this->identity($character);
        if (!$values) throw new \InvalidArgumentException('No character stat values provided.');
        $allowed = ['strength', 'agility', 'vitality', 'energy', 'leadership', 'levelup_points', 'zen', 'level', 'resets', 'grand_resets', 'pk_kills', 'pk_level', 'pk_time', 'map_number', 'map_x', 'map_y'];
        $needs = $this->offlineNeeds();
        $needs['character'] = ['domain' => 'character', 'roles' => array_merge(['name', 'account_id'], array_keys($values))];
        $ids = $this->identifiers($needs);
        $domain = $ids['character'];
        $table = $this->table($domain);
        $where = $this->quote($domain['columns']['name']) . ' = ? AND ' . $this->quote($domain['columns']['account_id']) . ' = ?';
        $columns = [];
        $select = [];
        $sets = [];
        foreach ($values as $role => $value) {
            if (!in_array($role, $allowed, true) || !is_int($value) || $value < 0) throw new \InvalidArgumentException('Invalid character stat assignment.');
            if (!isset($domain['columns'][$role])) throw new \DomainException('Required SDK column is not mapped: ' . $role);
            $column = $this->quote($domain['columns'][$role]);
            if (in_array($column, $columns, true)) throw new \DomainException('Ambiguous character stat mapping.');
            $select[] = $column . ' AS [stat_' . count($columns) . ']';
            $sets[] = $column . ' = ?';
            $columns[] = $column;
        }
        return $this->connections->get((string)$domain['connection'])->transaction(function(\dB $db) use ($account, $character, $table, $where, $values, $columns, $select, $sets, $ids): bool {
            $this->verifyOffline($db, $account, $ids);
            $rows = $db->fetchAllOrFail('SELECT TOP 2 ' . implode(', ', $select) . ' FROM ' . $table . ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK) WHERE ' . $where, [$character, $account]);
            if (count($rows) !== 1) throw new \DomainException('Character ownership is missing or ambiguous.');
            $params = array_merge(array_values($values), [$character, $account]);
            foreach ($columns as $index => $column) {
                $raw = $rows[0]['stat_' . $index] ?? null;
                if ((!is_int($raw) && !is_string($raw)) || !preg_match('/^[0-9]+$/D', (string)$raw)) throw new \DomainException('Existing character stat is invalid.');
                $previous = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($previous === false) throw new \DomainException('Existing character stat exceeds integer bounds.');
                $where .= ' AND ' . $column . ' = ?';
                $params[] = $previous;
            }
            $affected = $db->executeOrFail('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where, $params);
            if ($affected !== 1) throw new \DomainException('Concurrent or ambiguous character stat mutation.');
            return true;
        });
    }

    private function verifyOffline(\dB $db, string $account, array $ids): void
    {
        $status = $ids['status'];
        $grace = $this->policy['disconnect_grace_seconds'] ?? 5;
        if (!is_int($grace) || $grace < 0) throw new \DomainException('Invalid SDK disconnect grace policy.');
        $elapsed = '';
        if ($grace > 0) {
            $elapsed = ', DATEDIFF(SECOND,' . $this->quote($this->graceColumn($status)) . ',GETDATE()) AS disconnected_seconds';
        }
        $hint = ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)';
        $identity = $ids['account'];
        $accounts = $db->fetchAllOrFail('SELECT TOP 2 ' . $this->quote($identity['columns']['username']) . ' AS account_id FROM ' . $this->table($identity) . $hint . ' WHERE ' . $this->quote($identity['columns']['username']) . ' = ?', [$account]);
        if (count($accounts) !== 1) throw new \DomainException('Account identity is missing or ambiguous.');
        $rows = $db->fetchAllOrFail('SELECT TOP 2 ' . $this->quote($status['columns']['connect_stat']) . ' AS online' . $elapsed . ' FROM ' . $this->table($status) . $hint . ' WHERE ' . $this->quote($status['columns']['account_id']) . ' = ?', [$account]);
        // The rule is one rule and it lives in the SDK. This gateway gathers
        // the evidence; it does not decide what the evidence means.
        $evidence = [
            'status_records' => count($rows),
            'online' => $rows[0]['online'] ?? null,
            'elapsed_seconds' => $rows[0]['disconnected_seconds'] ?? null,
            'active' => false,
            'unreadable' => false,
        ];
        foreach ($this->mapping['offline_systems'] ?? [] as $activity) {
            if (!is_array($activity) || !in_array($activity['owner'] ?? null, ['account', 'character'], true) || empty($activity['key'])) throw new \DomainException('Offline activity ownership is not mapped; rescan or review the schema.');
            $active = '';
            $flagColumn = null;
            if (!empty($activity['active_column'])) {
                $flagColumn = 'o.' . $this->quote($activity['active_column']);
                // The interesting rows are the ones that carry a flag, and a
                // flag that could not be read is interesting too: it proves
                // nothing, so the account stays online.
                $active = ' AND (' . $flagColumn . ' <> 0 OR ' . $flagColumn . ' IS NULL)';
            } elseif (!preg_match('/offline|offtrade|offattack|offlevel/i', (string)$activity['table'])) {
                throw new \DomainException('Offline activity flag is not mapped.');
            }
            $sql = 'SELECT TOP 1 o.' . $this->quote($activity['key']) . ' AS active' . ($flagColumn !== null ? ', ' . $flagColumn . ' AS activity_flag' : '') . ' FROM ' . $this->table($activity) . ' o' . $hint;
            if ($activity['owner'] === 'account') {
                $sql .= ' WHERE o.' . $this->quote($activity['key']) . ' = ?';
            } else {
                $chr = $ids['character'] ?? null;
                if ($chr === null) throw new \DomainException('Offline activity ownership is not mapped; rescan or review the schema.');
                $sql .= ' JOIN ' . $this->table($chr) . ' c' . $hint . ' ON c.' . $this->quote($chr['columns']['name']) . ' COLLATE DATABASE_DEFAULT = o.' . $this->quote($activity['key']) . ' COLLATE DATABASE_DEFAULT WHERE c.' . $this->quote($chr['columns']['account_id']) . ' = ?';
            }
            $activityRows = $db->fetchAllOrFail($sql . $active, [$account]);
            if (!$activityRows) continue;
            if ($flagColumn === null) { $evidence['active'] = true; continue; }
            $value = $activityRows[0]['activity_flag'] ?? null;
            if ($value === null) { $evidence['unreadable'] = true; continue; }
            if ((int)$value !== 0) $evidence['active'] = true;
        }
        switch (OfflineProof::prove($evidence, $grace)) {
            case OfflineProof::PROVEN_OFFLINE:
                break;
            case OfflineProof::GRACE_NOT_ELAPSED:
                throw new \DomainException('Disconnect grace period is not proven elapsed.');
            case OfflineProof::ACTIVITY_ACTIVE:
            case OfflineProof::ACTIVITY_UNREADABLE:
                throw new \DomainException('Account has active offline gameplay.');
            default:
                throw new \DomainException('Account is not proven offline.');
        }
    }

    /**
     * The identifiers one write addresses.
     *
     * The reviewed mapping owns the identifiers an activated draft publishes
     * and the discovery owns the rest. A write never mixes the two: every
     * identifier of one operation comes from one authority, so the offline
     * proof and the write it authorizes describe the same schema.
     *
     * @param array<string,array{domain:string,roles:string[]}> $needs
     * @return array<string,array{table:string,connection:?string,schema:string,columns:array<string,string>}>
     */
    private function identifiers(array $needs): array
    {
        $reviewed = $this->reviewedIdentifiers($needs);
        if ($reviewed !== null) return $reviewed;
        $resolved = [];
        foreach ($needs as $group => $need) {
            $domain = $this->mapping['domains'][$need['domain']] ?? [];
            if (($domain['status'] ?? '') !== 'matched') throw new \DomainException('Required SDK domain is not mapped: ' . $need['domain']);
            $columns = [];
            foreach ($need['roles'] as $role) {
                $column = $domain['columns'][$role] ?? [];
                if (($column['status'] ?? '') !== 'matched' || empty($column['column'])) throw new \DomainException('Required SDK column is not mapped: ' . $role);
                $columns[$role] = (string)$column['column'];
            }
            $resolved[$group] = ['table' => (string)$domain['table'], 'connection' => $domain['connection'] ?? null,
                'schema' => (string)($domain['schema'] ?? 'dbo'), 'columns' => $columns];
        }
        return $resolved;
    }

    /**
     * The reviewed identifiers, or null when the draft does not name all of them.
     *
     * @param array<string,array{domain:string,roles:string[]}> $needs
     * @return array<string,array{table:string,connection:?string,schema:string,columns:array<string,string>}>|null
     */
    private function reviewedIdentifiers(array $needs): ?array
    {
        if (!ReviewedMapping::active()) return null;
        $resolved = [];
        foreach ($needs as $group => $need) {
            $view = ReviewedMapping::view($need['domain']);
            if ($view === null || $view['connection'] === null) return null;
            $columns = [];
            foreach ($need['roles'] as $role) {
                $column = $view['columns'][$role] ?? null;
                if ($column === null) return null;
                $columns[$role] = $column;
            }
            $resolved[$group] = ['table' => $view['table'], 'connection' => $view['connection'],
                'schema' => 'dbo', 'columns' => $columns];
        }
        return $resolved;
    }

    /**
     * The identifiers the offline proof addresses.
     *
     * The proof joins the discovered activity tables with the character
     * table, so the character identifiers belong to the proof whenever a
     * discovered activity is owned by a character.
     *
     * @return array<string,array{domain:string,roles:string[]}>
     */
    private function offlineNeeds(): array
    {
        $needs = self::OFFLINE_NEEDS;
        foreach ($this->mapping['offline_systems'] ?? [] as $activity) {
            if (is_array($activity) && ($activity['owner'] ?? null) === 'character') {
                $needs['character'] = ['domain' => 'character', 'roles' => ['name', 'account_id']];
                break;
            }
        }
        return $needs;
    }

    /**
     * The domain that owns an account-scoped currency.
     *
     * The currency vocabulary names the domain of every currency the platform
     * declares. A currency the vocabulary does not name is a discovery fact,
     * and its owner is the domain the discovery measured it in.
     *
     * @param array<string,mixed> $descriptor
     * @return array{domain:string,role:string}
     */
    private function currencyOwner(string $code, array $descriptor): array
    {
        $entry = SemanticMapper::currencyVocabulary()[$code] ?? null;
        if ($entry !== null && $entry['scope'] === 'account') {
            return ['domain' => $entry['domain'], 'role' => $entry['identifier']];
        }
        foreach (['account' => 'username', 'cashshop' => 'account_id', 'legacy_credits' => 'account_id'] as $domainName => $role) {
            $domain = $this->mapping['domains'][$domainName] ?? [];
            if (($domain['status'] ?? '') !== 'matched') continue;
            if (($descriptor['table'] ?? null) === ($domain['table'] ?? null)
                && ($descriptor['connection'] ?? null) === ($domain['connection'] ?? null)
                && ($descriptor['identifier_column'] ?? null) === ($domain['columns'][$role]['column'] ?? null)) {
                return ['domain' => $domainName, 'role' => $role];
            }
        }
        throw new \DomainException('Account currency has no reviewed username ownership mapping.');
    }

    /**
     * The column that proves how long the account has been disconnected.
     *
     * The disconnect grace is a deployment policy and the disconnection time
     * is a measurement of the schema rather than a reviewed mapping, so the
     * column stays with the discovery. It must be a column the discovery
     * measured in the table this write addresses, or the grace cannot be
     * proven and the write stops.
     *
     * @param array<string,mixed> $status
     */
    private function graceColumn(array $status): string
    {
        $domain = $this->mapping['domains']['online_status'] ?? [];
        $measured = $domain['columns']['disconnected_at']['column'] ?? null;
        if (!is_string($measured) || $measured === '') throw new \DomainException('The disconnect grace column is not mapped.');
        $measuredTable = $domain['table'] ?? null;
        if (!is_string($measuredTable) || strcasecmp($measuredTable, (string)$status['table']) !== 0) {
            throw new \DomainException('The disconnect grace column is not measured in the table this write addresses.');
        }
        return $measured;
    }

    private function table(array $descriptor): string
    {
        return $this->connections->qualifiedTable((string)($descriptor['connection'] ?? ''), (string)($descriptor['table'] ?? ''), (string)($descriptor['schema'] ?? 'dbo'));
    }

    private function quote(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) throw new \DomainException('Invalid SDK SQL identifier.');
        return '[' . $identifier . ']';
    }

    private function identity(string $identity): void
    {
        if ($identity === '' || strlen($identity) > 128 || trim($identity) !== $identity || preg_match('/[\x00-\x1f\x7f]/', $identity)) throw new \InvalidArgumentException('Invalid SDK account or character identity.');
    }
}

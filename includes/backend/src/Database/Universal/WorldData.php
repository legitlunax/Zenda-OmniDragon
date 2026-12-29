<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;

/** Explicit projections over discovered mappings. Never consults process-global legacy constants. */
final class WorldData implements WorldDataInterface
{
    private ConnectionProvider $connections;
    private array $mapping;
    private CapabilityRegistry $capabilities;

    // Required roles, optional roles, and feature gate. No public arbitrary-table/SQL API.
    private const READS = [
        'account' => ['account', ['username'], [], null],
        'characters' => ['character', ['account_id', 'name', 'class', 'level'], ['resets', 'grand_resets', 'levelup_points', 'strength', 'agility', 'vitality', 'energy', 'leadership', 'experience', 'zen'], null],
        'masterProgression' => ['master_level', ['name', 'master_level'], ['master_exp', 'master_next_exp', 'master_point', 'fourth_skill_point'], 'master_progression'],
        'gens' => ['gens', ['name', 'family', 'contribution'], ['rank'], 'gens'],
        'guild' => ['guild', ['name', 'master'], ['score', 'notice', 'union', 'number'], null],
        'guildMembers' => ['guild_member', ['guild_name', 'character_name'], ['status', 'level'], null],
        'vip' => ['vip', ['account_id', 'vip_type', 'vip_date'], [], null],
        'cashShop' => ['cashshop', ['account_id'], ['wcoinc', 'wcoinp', 'goblin', 'ruud', 'at'], null],
    ];

    public function __construct(ConnectionProvider $connections, array $mapping, ?CapabilityRegistry $capabilities = null)
    {
        $this->connections = $connections;
        $this->mapping = $mapping;
        $this->capabilities = $capabilities ?? new CapabilityRegistry();
    }

    public function coverage(): array
    {
        $result = [];
        foreach (array_keys(self::READS) as $operation) {
            try {
                $descriptor = $this->descriptor($operation);
                $result[$operation] = ['supported' => true, 'fields' => array_keys($descriptor['projection'])];
            } catch (\DomainException $exception) {
                $result[$operation] = ['supported' => false, 'fields' => [], 'reason' => $exception->getMessage()];
            }
        }
        $result['character'] = $result['characters'];
        foreach (['masterProgression', 'gens'] as $operation) {
            if (!$result['character']['supported']) {
                $result[$operation] = ['supported' => false, 'fields' => [], 'reason' => 'Character ownership mapping is unavailable.'];
            }
        }
        return $result;
    }

    public function account(string $account): ?array { return $this->first($this->read('account', ['username' => $account])); }
    public function characters(string $account): array { return $this->read('characters', ['account_id' => $account], 'name'); }
    public function character(string $account, string $character): ?array { return $this->first($this->read('characters', ['account_id' => $account, 'name' => $character])); }
    public function masterProgression(string $account, string $character): ?array { return $this->characterDomain('masterProgression', $account, $character); }
    public function gens(string $account, string $character): ?array { return $this->characterDomain('gens', $account, $character); }
    public function guild(string $guild): ?array { return $this->first($this->read('guild', ['name' => $guild])); }
    public function guildMembers(string $guild): array { return $this->read('guildMembers', ['guild_name' => $guild], 'character_name'); }
    public function vip(string $account): ?array { return $this->first($this->read('vip', ['account_id' => $account])); }
    public function cashShop(string $account): ?array { return $this->first($this->read('cashShop', ['account_id' => $account])); }

    private function characterDomain(string $operation, string $account, string $character): ?array
    {
        $descriptor = $this->descriptor($operation);
        $indexed = isset($descriptor['scope']['character_index']);
        $owner = $this->first($this->read('characters', ['account_id' => $account, 'name' => $character], null, $indexed));
        if ($owner === null) return null;
        $scope = ['name' => $owner['name']];
        if ($indexed) {
            $index = $owner['character_index'] ?? null;
            if ((!is_int($index) && !is_string($index)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string)$index)) {
                throw new \DomainException('Invalid stable character identity.');
            }
            $scope['character_index'] = (string)$index;
        }
        if (isset($descriptor['scope']['account_id'])) $scope['account_id'] = $owner['account_id'];
        // A read, not a transactional ownership lock. Never use it to authorize mutations.
        return $this->first($this->read($operation, $scope));
    }

    private function descriptor(string $operation): array
    {
        [$domain, $required, $optional, $feature] = self::READS[$operation];
        if ($feature !== null && !$this->capabilities->supports($feature)) throw new \DomainException('SDK read feature is disabled: ' . $operation);
        $descriptor = $this->mapping['domains'][$domain] ?? [];
        if (($descriptor['status'] ?? '') !== 'matched') throw new \DomainException('SDK read domain is not matched: ' . $operation);
        if (!in_array($descriptor['connection'] ?? null, ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'], true)) throw new \DomainException('SDK read connection is not mapped: ' . $operation);
        $this->quote($descriptor['table'] ?? '');
        $this->quote($descriptor['schema'] ?? 'dbo');
        $projection = [];
        foreach (array_merge($required, $optional) as $role) {
            $column = $descriptor['columns'][$role] ?? [];
            if (($column['status'] ?? '') !== 'matched') {
                if (in_array($role, $required, true)) throw new \DomainException('Required SDK read role is not matched: ' . $operation . '.' . $role);
                continue;
            }
            $this->quote($column['column'] ?? '');
            $projection[$role] = $column['column'];
        }
        if ($operation === 'cashShop' && count($projection) < 2) throw new \DomainException('No CashShop currency is mapped.');
        $scope = $projection;
        if (in_array($operation, ['masterProgression', 'gens'], true)) {
            foreach (['character_index', 'account_id'] as $role) {
                $column = $descriptor['columns'][$role] ?? [];
                if (in_array($column['status'] ?? 'missing', ['missing', 'unsupported'], true)) continue;
                if (($column['status'] ?? '') !== 'matched') throw new \DomainException('Progression identity is unresolved: ' . $role);
                $this->quote($column['column'] ?? '');
                $scope[$role] = $column['column'];
            }
            $owner = $this->descriptor('characters');
            if (isset($scope['character_index'])) {
                $index = $owner['columns']['character_index'] ?? [];
                if (($index['status'] ?? '') !== 'matched') throw new \DomainException('Stable character identity is not mapped.');
                $this->quote($index['column'] ?? '');
            }
        }
        $descriptor['projection'] = $projection;
        $descriptor['scope'] = $scope;
        return $descriptor;
    }

    private function read(string $operation, array $scope, ?string $order = null, bool $includeIdentity = false): array
    {
        foreach ($scope as $value) {
            if (trim($value) === '' || strlen($value) > 128 || preg_match('/[\x00-\x1F\x7F]/', $value)) throw new \InvalidArgumentException('Invalid SDK read identity.');
        }
        $descriptor = $this->descriptor($operation);
        if ($includeIdentity) {
            $column = $descriptor['columns']['character_index'] ?? [];
            if (($column['status'] ?? '') !== 'matched') throw new \DomainException('Stable character identity is not mapped.');
            $this->quote($column['column'] ?? '');
            $descriptor['projection']['character_index'] = $column['column'];
        }
        $select = [];
        foreach ($descriptor['projection'] as $role => $column) $select[] = $this->quote($column) . ' AS ' . $this->quote($role);
        $where = [];
        foreach ($scope as $role => $value) $where[] = $this->quote($descriptor['scope'][$role]) . ' = ?';
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $this->quote($descriptor['schema'] ?? 'dbo') . '.' . $this->quote($descriptor['table']) . ' WHERE ' . implode(' AND ', $where);
        if ($order !== null) $sql .= ' ORDER BY ' . $this->quote($descriptor['projection'][$order]);
        // Do not coerce decimal/bigint experience or balances to floats or truncate them to PHP integers.
        return $this->connections->get($descriptor['connection'])->fetchAllOrFail($sql, array_values($scope));
    }

    private function first(array $rows): ?array
    {
        if (count($rows) > 1) throw new \DomainException('SDK identity resolved to multiple rows.');
        return $rows[0] ?? null;
    }

    private function quote($identifier): string
    {
        if (!is_string($identifier) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) throw new \DomainException('Invalid SDK read identifier.');
        return '[' . $identifier . ']';
    }
}
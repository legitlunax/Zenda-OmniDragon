<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Universal Guild & GuildMember Schema Adapter.
 *
 * Reconciles structural divergences across classic (97d/99b), modern (S6/S8),
 * and contemporary (Season 21) MU Online game databases:
 * - GuildMember.G_Status vs GuildMember.G_Level (status code projection)
 * - Guild.G_Count vs Guild.MemberCount vs absent member counts
 * - Guild.G_Union / G_Rival presence and fallback
 * - Character.ResetCount vs Character.Resets
 * - Adaptive member insertion and count synchronization
 */
final class GuildSchemaAdapter
{
    /** @var array<string, bool> Lowercase column index for Guild table */
    private array $guildColumns;

    /** @var array<string, bool> Lowercase column index for GuildMember table */
    private array $memberColumns;

    /** @var array<string, bool> Lowercase column index for Character table */
    private array $characterColumns;

    /**
     * @param array<int|string, string|mixed> $guildColumns
     * @param array<int|string, string|mixed> $memberColumns
     * @param array<int|string, string|mixed> $characterColumns
     */
    public function __construct(
        array $guildColumns = [],
        array $memberColumns = [],
        array $characterColumns = []
    ) {
        $this->guildColumns = self::indexColumns($guildColumns);
        $this->memberColumns = self::indexColumns($memberColumns);
        $this->characterColumns = self::indexColumns($characterColumns);
    }

    /**
     * Create an adapter instance from a catalog structure or database metadata dictionary.
     *
     * @param array<string, mixed> $tables Keyed by table name (e.g. 'guild', 'guildmember', 'character')
     * @return self
     */
    public static function fromCatalog(array $tables): self
    {
        $findColumns = static function (array $tables, array $aliases): array {
            foreach ($aliases as $alias) {
                foreach ($tables as $name => $def) {
                    if (strcasecmp((string)$name, $alias) === 0) {
                        if (isset($def['columns']) && is_array($def['columns'])) {
                            return array_keys($def['columns']);
                        }
                        if (is_array($def)) {
                            return array_keys($def);
                        }
                    }
                }
            }
            return [];
        };

        $guildCols = $findColumns($tables, ['guild', 'dbo.guild']);
        $memberCols = $findColumns($tables, ['guildmember', 'guild_member', 'dbo.guildmember']);
        $charCols = $findColumns($tables, ['character', 'dbo.character']);

        return new self($guildCols, $memberCols, $charCols);
    }

    /**
     * Normalize arbitrary column arrays into a lowercase lookup dictionary.
     *
     * @param array<int|string, mixed> $columns
     * @return array<string, bool>
     */
    private static function indexColumns(array $columns): array
    {
        $index = [];
        foreach ($columns as $key => $val) {
            $name = is_string($val) ? $val : (is_string($key) ? $key : '');
            $name = trim($name);
            if ($name !== '') {
                $index[strtolower($name)] = true;
            }
        }
        return $index;
    }

    public function hasGuildColumn(string $column): bool
    {
        return isset($this->guildColumns[strtolower($column)]);
    }

    public function hasMemberColumn(string $column): bool
    {
        return isset($this->memberColumns[strtolower($column)]);
    }

    public function hasCharacterColumn(string $column): bool
    {
        return isset($this->characterColumns[strtolower($column)]);
    }

    public function hasStatus(): bool
    {
        return $this->hasMemberColumn('g_status');
    }

    public function hasLevel(): bool
    {
        return $this->hasMemberColumn('g_level');
    }

    public function hasUnion(): bool
    {
        return $this->hasGuildColumn('g_union');
    }

    public function hasRival(): bool
    {
        return $this->hasGuildColumn('g_rival');
    }

    public function hasGuildCount(): bool
    {
        return $this->hasGuildColumn('g_count');
    }

    public function hasMemberCount(): bool
    {
        return $this->hasGuildColumn('membercount');
    }

    public function hasResetCount(): bool
    {
        return $this->hasCharacterColumn('resetcount');
    }

    public function hasResets(): bool
    {
        return $this->hasCharacterColumn('resets');
    }

    public function hasGrandResets(): bool
    {
        return $this->hasCharacterColumn('masterresetcount') || $this->hasCharacterColumn('grandresets');
    }

    public function hasGuildPoint(): bool
    {
        return $this->hasGuildColumn('guildpoint');
    }

    public function hasDevote(): bool
    {
        return $this->hasMemberColumn('devote');
    }

    public function hasTotalDevote(): bool
    {
        return $this->hasGuildColumn('totaldevote');
    }

    /**
     * Generate adaptive SQL expression for the member status rank.
     *
     * In Season 6+ / modern emulators, G_Status is:
     * - 128: Guild Master
     * - 64: Assistant Guild Master
     * - 32: Battle Master
     * - 0: Regular Member
     *
     * In 97d Classic (e.g. DarksTeam), G_Status does not exist; G_Level is:
     * - 1: Guild Master
     * - 0: Regular Member
     * This method projects G_Level=1 to 128 so calling code receives uniform numeric roles.
     */
    public function memberStatusSelect(string $prefix = 'm'): string
    {
        $p = $prefix !== '' ? $prefix . '.' : '';
        if ($this->hasStatus()) {
            return $p . 'G_Status';
        }
        if ($this->hasLevel()) {
            return '(CASE WHEN ' . $p . 'G_Level = 1 THEN 128 ELSE 0 END) AS G_Status';
        }
        return '0 AS G_Status';
    }

    /**
     * Generate ORDER BY fragment for member list prioritizing guild leadership.
     */
    public function memberStatusOrderBy(string $prefix = 'm'): string
    {
        $p = $prefix !== '' ? $prefix . '.' : '';
        if ($this->hasStatus()) {
            return $p . 'G_Status DESC, ' . $p . 'Name ASC';
        }
        if ($this->hasLevel()) {
            return $p . 'G_Level DESC, ' . $p . 'Name ASC';
        }
        return $p . 'Name ASC';
    }

    /**
     * Generate adaptive SQL expression for character resets.
     */
    public function characterResetSelect(string $prefix = 'c'): string
    {
        $p = $prefix !== '' ? $prefix . '.' : '';
        if ($this->hasResetCount()) {
            return $p . 'ResetCount';
        }
        if ($this->hasResets()) {
            return $p . 'Resets AS ResetCount';
        }
        return '0 AS ResetCount';
    }

    /**
     * Build the standard member roster SELECT query adapted to the active schema.
     */
    public function buildRosterQuery(string $memberTable = 'dbo.GuildMember', string $charTable = 'dbo.Character'): string
    {
        $status = $this->memberStatusSelect('m');
        $resets = $this->characterResetSelect('c');
        $orderBy = $this->memberStatusOrderBy('m');

        return "SELECT m.Name, {$status}, c.cLevel, c.Class, {$resets} FROM {$memberTable} m LEFT JOIN {$charTable} c ON c.Name = m.Name WHERE m.G_Name = ? ORDER BY {$orderBy}";
    }

    /**
     * Generate column names, placeholders, and parameter bindings for inserting a member.
     *
     * @return array{columns: array<int, string>, placeholders: array<int, string>, params: array<int, mixed>}
     */
    public function buildMemberInsert(string $name, string $guildName, bool $isMaster = false): array
    {
        $cols = ['Name', 'G_Name'];
        $placeholders = ['?', '?'];
        $params = [$name, $guildName];

        if ($this->hasLevel()) {
            $cols[] = 'G_Level';
            $placeholders[] = '?';
            $params[] = $isMaster ? 1 : 0;
        }

        if ($this->hasStatus()) {
            $cols[] = 'G_Status';
            $placeholders[] = '?';
            $params[] = $isMaster ? 128 : 0;
        }

        return [
            'columns' => $cols,
            'placeholders' => $placeholders,
            'params' => $params,
        ];
    }

    /**
     * Generate column names, placeholders, and parameter bindings for creating a guild.
     *
     * @param string $name Guild name (2-8 chars)
     * @param string $master Master character name
     * @param string $markHex 64-character hex string representing 32-byte emblem
     * @param array<string, mixed> $extra Optional values
     * @return array{columns: array<int, string>, placeholders: array<int, string>, params: array<int, mixed>}
     */
    public function buildGuildInsert(string $name, string $master, string $markHex, array $extra = []): array
    {
        $cols = ['G_Name', 'G_Master', 'G_Mark', 'G_Score'];
        $placeholders = ['?', '?', 'CONVERT(varbinary(32), CONVERT(varchar(64), ?), 2)', '0'];
        $params = [$name, $master, $markHex];

        $optionalDefaults = [
            'G_Count' => '1',
            'MemberCount' => '1',
            'G_Notice' => "''",
            'G_Type' => '0',
            'G_Rival' => '0',
            'G_Union' => '0',
            'GuildPoint' => '0',
        ];

        foreach ($optionalDefaults as $col => $defaultSql) {
            if ($this->hasGuildColumn($col)) {
                $cols[] = $col;
                if (isset($extra[$col])) {
                    $placeholders[] = '?';
                    $params[] = $extra[$col];
                } else {
                    $placeholders[] = $defaultSql;
                }
            }
        }

        return [
            'columns' => $cols,
            'placeholders' => $placeholders,
            'params' => $params,
        ];
    }

    /**
     * Generate SET fragments and bindings for synchronizing member counts on the Guild row.
     *
     * @return array{sql: string, params: array<int, mixed>}
     */
    public function buildSyncCount(string $guildName, int $guildId, string $guildTable = 'dbo.Guild', string $memberTable = 'dbo.GuildMember'): array
    {
        $sets = [];
        $params = [];

        foreach (['G_Count', 'MemberCount'] as $col) {
            if ($this->hasGuildColumn($col)) {
                $sets[] = $col . ' = (SELECT COUNT(*) FROM ' . $memberTable . ' WHERE G_Name = ?)';
                $params[] = $guildName;
            }
        }

        if (empty($sets)) {
            return ['sql' => '', 'params' => []];
        }

        $params[] = $guildId;
        $sql = 'UPDATE ' . $guildTable . ' SET ' . implode(', ', $sets) . ' WHERE Number = ?';

        return [
            'sql' => $sql,
            'params' => $params,
        ];
    }

    /**
     * Normalize a roster member row for clean consumption by UI templates and API.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function normalizeMemberRow(array $row): array
    {
        $status = (int)($row['G_Status'] ?? $row['status'] ?? 0);
        $roles = [128 => 'Guild Master', 64 => 'Assistant Master', 32 => 'Battle Master'];
        $roleName = $roles[$status] ?? 'Miembro';

        return [
            'Name' => (string)($row['Name'] ?? $row['name'] ?? ''),
            'G_Status' => $status,
            'role_name' => $roleName,
            'cLevel' => (int)($row['cLevel'] ?? $row['clevel'] ?? 0),
            'Class' => (int)($row['Class'] ?? $row['class'] ?? 0),
            'ResetCount' => (int)($row['ResetCount'] ?? $row['Resets'] ?? $row['resets'] ?? 0),
        ];
    }
}


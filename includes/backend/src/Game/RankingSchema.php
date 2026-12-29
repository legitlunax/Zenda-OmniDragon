<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Database\Universal\ReviewedMapping;

/** Adapt only generated native presets, never arbitrary administrator SQL. No catalog queries. */
final class RankingSchema
{
    /** The alias views a generated preset is built from. */
    private const ALIASES = ['C'=>'character','M'=>'master_level','G'=>'gens','GM'=>'guild_member','GD'=>'guild'];

    public static function active(): array
    {
        if (!function_exists('backend')) return [];
        $kernel = \backend();
        return is_object($kernel) && method_exists($kernel, 'universalDb') ? $kernel->universalDb()->mapping() : [];
    }

    private static function quote(string $name): string
    {
        if ($name === '' || strlen($name) > 128 || preg_match('/[\x00-\x1f]/', $name)) throw new \DomainException('Invalid ranking identifier.');
        return '['.str_replace(']', ']]', $name).']';
    }

    private static function table(array $source): string
    {
        $parts = [];
        if (!empty($source['database'])) $parts[] = self::quote($source['database']);
        elseif (($source['connection'] ?? 'MuOnline') !== 'MuOnline') throw new \DomainException('Ranking database location is unavailable; refresh schema discovery.');
        $parts[] = self::quote($source['schema'] ?? 'dbo');
        $parts[] = self::quote($source['table']);
        return implode('.', $parts);
    }

    public static function hasField(array $source, string $field): bool
    {
        if (($source['status'] ?? '') !== 'matched') return false;
        foreach ($source['columns'] ?? [] as $column) if (($column['status'] ?? '') === 'matched' && ($column['column'] ?? null) === $field) return true;
        return false;
    }

    /**
     * The reviewed domain views of a generated preset.
     *
     * An activated draft owns the aliases it names: the reviewed table, the
     * reviewed columns and the reviewed connection. An alias the draft does
     * not name - the native event tables have no name in the draft vocabulary
     * - keeps the discovery answer, because the draft is silent about it.
     *
     * @param array<string,mixed> $schema The discovery mapping.
     * @return array<string,array<string,mixed>>
     */
    public static function sources(array $schema): array
    {
        $sources = [];
        foreach (self::ALIASES as $alias => $domain) {
            $sources[$alias] = self::draftSource($domain, $schema) ?? ($schema['domains'][$domain] ?? []);
        }
        return $sources;
    }

    /**
     * The draft's reviewed view of a domain, or null when the draft does not name it.
     *
     * The reviewed identifiers are the ones the draft publishes. The reviewed
     * columns are the ones the draft publishes for that domain, so a preset
     * that names a column the draft does not review is not offered, instead
     * of borrowing the column of an inferred table.
     *
     * @param array<string,mixed> $schema The discovery mapping.
     * @return array<string,mixed>|null
     */
    public static function draftSource(string $domain, array $schema): ?array
    {
        $view = ReviewedMapping::view($domain);
        if ($view === null) return null;
        $columns = [];
        foreach ($view['columns'] as $role => $column) {
            $columns[$role] = ['status' => 'matched', 'column' => $column];
        }
        $connection = $view['connection'] ?? 'MuOnline';
        return [
            'domain' => $domain, 'status' => 'matched', 'table' => $view['table'], 'schema' => 'dbo',
            'connection' => $connection, 'database' => self::databaseFor($connection, $schema),
            'columns' => $columns, 'authority' => 'draft',
        ];
    }

    /** The database of a logical connection, as the discovery measured it. */
    private static function databaseFor(string $connection, array $schema): ?string
    {
        foreach (($schema['domains'] ?? []) as $domain) {
            if (($domain['connection'] ?? null) === $connection && !empty($domain['database'])) {
                return (string)$domain['database'];
            }
        }
        return null;
    }

    public static function adapt(array $presets, array $schema): array
    {
        if (empty($schema['domains'])) return $presets;
        $base = self::sources($schema);
        foreach ($presets as $key => &$preset) {
            $sources = $base;
            if ($key === 'guilds' || $key === 'gvg') $sources['G'] = $sources['GD'];
            if ($key === 'general') {
                $joins = preg_split('/(?=LEFT JOIN)/', $preset['join'], -1, PREG_SPLIT_NO_EMPTY);
                $valid = [];
                foreach ($joins as $join) {
                    preg_match_all('/\b(C|M|G|GM|GD)\.\[([^\]]+)\]/', $join, $fields, PREG_SET_ORDER);
                    foreach ($fields as $field) if (!self::hasField($sources[$field[1]], $field[2])) continue 2;
                    $valid[] = trim($join);
                }
                $preset['join'] = implode(' ', $valid);
            }
            $event = $schema['events'][$key] ?? null;
            $isEvent = preg_match('/^\[Ranking[^\]]+\] R$/D', $preset['from']) === 1;
            if ($isEvent) {
                if (!$event) { unset($presets[$key]); continue; }
                $eventColumns = array_change_key_case(array_combine($event['columns'], $event['columns']), CASE_LOWER);
                // Legacy BC/DS tables store the same total-score metric as Point.
                if (in_array($key, ['bloodcastle','devilsquare'], true) && !isset($eventColumns['score']) && isset($eventColumns['point'])) $eventColumns['score'] = $eventColumns['point'];
                $identity = $key === 'gvg' ? ['Guild','G_Name','GuildName'] : ['Name','CharName','CharacterName'];
                $identityColumn = null;
                foreach ($identity as $candidate) if (isset($eventColumns[strtolower($candidate)])) { $identityColumn = $eventColumns[strtolower($candidate)]; break; }
                if ($identityColumn === null) { unset($presets[$key]); continue; }
                $preset['join'] = str_replace($key === 'gvg' ? 'R.[Guild]' : 'R.[Name]', 'R.'.self::quote($identityColumn), $preset['join']);
                $scores = [];
                preg_match_all('/R\.\[([^\]]+)\]/', $preset['select'], $matches);
                foreach ($matches[1] as $column) {
                    $actual = $eventColumns[strtolower($column)] ?? null;
                    if ($actual === null && in_array($column, ['Score_semanal','WinScore_semanal'], true)) {
                        $preset['select'] = preg_replace('/,\s*R\.\['.$column.'\]/', '', $preset['select']);
                        $preset['orderby'] = str_replace('R.['.$column.'] DESC,', '', $preset['orderby']);
                        $preset['columns'] = json_encode(array_values(array_filter(json_decode($preset['columns'], true), static function(array $entry) use ($column): bool { return $entry['col'] !== $column; })), JSON_THROW_ON_ERROR);
                        continue;
                    }
                    if ($actual === null) { unset($presets[$key]); continue 2; }
                    $scores[$column] = $actual;
                }
                foreach ($scores as $column => $actual) foreach (['select','orderby'] as $part) $preset[$part] = str_replace('R.['.$column.']', 'R.'.self::quote($actual).($part === 'select' && $actual !== $column ? ' AS '.self::quote($column) : ''), $preset[$part]);
                $preset['from'] = self::table($event).' R';
            }
            // Every alias-qualified native field must be present in the selected domain.
            $sql = implode(' ', array_intersect_key($preset, array_flip(['select','join','where','orderby'])));
            preg_match_all('/\b(C|M|G|GM|GD)\.\[([^\]]+)\]/', $sql, $references, PREG_SET_ORDER);
            foreach ($references as $reference) {
                $source = $sources[$reference[1]];
                $columns = [];
                foreach ($source['columns'] ?? [] as $column) if (($column['status'] ?? '') === 'matched') $columns[] = $column['column'];
                if (($source['status'] ?? '') !== 'matched' || !in_array($reference[2], $columns, true)) { unset($presets[$key]); continue 2; }
            }
            foreach (['from','join'] as $part) {
                $preset[$part] = preg_replace_callback('/\[([^\]]+)\] (C|M|G|GM|GD)(?=\s|$)/', static function(array $match) use ($sources): string { return self::table($sources[$match[2]]).' '.$match[2]; }, $preset[$part]);
            }
            if ($key === 'onlineplayers') {
                $character = $sources['C'];
                if (($character['status'] ?? '') !== 'matched') { unset($presets[$key]); continue; }
                // Remove stable result aliases before checking native source fields.
                $sourceFields = preg_replace('/\s+AS\s+\[?[A-Za-z_][A-Za-z0-9_]*\]?/i', '', $preset['select']);
                preg_match_all('/\[([^\]]+)\]/', $sourceFields.' '.$preset['orderby'], $bare);
                $columns = array_column(array_filter($character['columns'], static function(array $column): bool { return ($column['status'] ?? '') === 'matched'; }), 'column');
                foreach ($bare[1] as $column) if (!in_array($column, $columns, true)) { unset($presets[$key]); continue 2; }
                $preset['from'] = self::table($character);
            }
            // Only name-based generated joins are collated; numeric index joins stay numeric.
            $preset['join'] = preg_replace('/((?:R|C|M|G|GM|GD)\.\[[^\]]+\])=((?:C|M|G|GM|GD)\.\[[^\]]+\])/', '$1 COLLATE DATABASE_DEFAULT=$2 COLLATE DATABASE_DEFAULT', $preset['join']);
            foreach (['_CLMN_ML_CHARIDX_','_CLMN_GENS_CHARIDX_'] as $constant) {
                $value = PublishedAuthority::mapping($constant) ?? ($schema['constants'][$constant] ?? null);
                if (!is_string($value) || $value === '') continue;
                $column = preg_quote($value, '/');
                $preset['join'] = preg_replace('/((?:M|G)\.\['.$column.'\]) COLLATE DATABASE_DEFAULT=(C\.\[[^\]]+\]) COLLATE DATABASE_DEFAULT/', '$1=$2', $preset['join']);
            }
        }
        unset($preset);
        return $presets;
    }
}

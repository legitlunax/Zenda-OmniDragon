<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/**
 * Prepare compact, publicly visible player and guild rankings for the homepage.
 *
 * Every group is shaped from its own definition so an administrator can add
 * or reorder rankings without touching the template. One unavailable ranking
 * drops only its own group; the remaining homepage panels still render.
 */
final class HomeRankings
{
    private $rankingsFactory;
    private int $limit;

    public function __construct(callable $rankingsFactory, int $limit = 10)
    {
        $this->rankingsFactory = $rankingsFactory;
        $this->limit = max(1, min(10, $limit));
    }

    public function read(): array
    {
        $groups = [];
        try {
            $reader = ($this->rankingsFactory)();
            $definitions = $reader->loadAll();
        } catch (\Throwable $error) {
            return ['groups'=>[], 'limit'=>$this->limit];
        }
        if (!is_array($definitions)) return ['groups'=>[], 'limit'=>$this->limit];
        foreach ($definitions as $definition) {
            if (!is_array($definition) || !is_string($definition['slug'] ?? null) || !preg_match('/\A[a-zA-Z0-9_-]+\z/',$definition['slug'])) continue;
            try {
                if (!$reader->rankingVisible($definition['slug'])) continue;
                $rows = $reader->getOrFetch((string)$definition['slug']);
                $group = $this->_group($definition, is_array($rows) ? $rows : []);
                // A ranking without names yet would render an empty tab.
                if ($group['rows'] !== []) $groups[] = $group;
            } catch (\Throwable $error) {
                // Keep the other rankings when one source fails.
            }
        }
        return ['groups'=>$groups, 'limit'=>$this->limit];
    }

    private function _group(array $definition, array $rows): array
    {
        $columns = json_decode((string)($definition['columns_definition'] ?? ''), true);
        if (!is_array($columns)) $columns = [];
        $nameColumn = self::_nameColumn($columns);
        $metrics = self::_metrics($columns, $nameColumn, (string)($definition['query_orderby'] ?? ''));
        $guild = false;
        foreach ($columns as $column) if (is_array($column) && ($column['col'] ?? '') === $nameColumn && ($column['type'] ?? '') === 'guild_name') $guild = true;
        if ($nameColumn === 'G_Name') $guild = true;
        $entries = [];
        foreach (array_slice(array_values($rows), 0, $this->limit) as $index => $row) {
            if (!is_array($row)) continue;
            $rowGuild = $guild;
            $name = is_scalar($row[$nameColumn] ?? null) ? trim((string)$row[$nameColumn]) : '';
            if ($name === '' && $nameColumn === 'Name' && is_scalar($row['G_Name'] ?? null)) { $name = trim((string)$row['G_Name']); $rowGuild = true; }
            if ($name === '') continue;
            $values = [];
            foreach ($metrics as $metric) {
                $formatted = self::_format($row, $metric);
                if ($formatted !== '') $values[] = $metric + ['value'=>$formatted];
            }
            $entries[] = [
                'position'=>$index + 1,
                'name'=>$name,
                'class'=>is_numeric($row['Class'] ?? null) ? (int)$row['Class'] : 0,
                'kind'=>$rowGuild ? 'guild' : 'player',
                'mark'=>is_string($row['G_Mark'] ?? null) && preg_match('/\A[0-9a-fA-F]{64}\z/',$row['G_Mark']) ? $row['G_Mark'] : '',
                'guild'=>is_scalar($row['_guild_name'] ?? null) ? (string)$row['_guild_name'] : '',
                'values'=>$values,
            ];
        }
        return [
            'key'=>(string)$definition['slug'],
            'title'=>(string)($definition['title'] ?? $definition['slug']),
            'route'=>'rankings/'.(string)$definition['slug'].'/',
            'rows'=>$entries,
        ];
    }

    /** @return string The column holding the player or guild name. */
    private static function _nameColumn(array $columns): string
    {
        foreach ($columns as $column) {
            if (is_array($column) && ($column['type'] ?? '') === 'character_name' && !empty($column['col'])) return (string)$column['col'];
        }
        foreach ($columns as $column) {
            if (is_array($column) && ($column['type'] ?? '') === 'guild_name' && !empty($column['col'])) return (string)$column['col'];
        }
        return 'Name';
    }

    /**
     * Prefer the leading sort statistic, otherwise the first numeric column.
     * Never expose arbitrary text/metadata just to fill the metric slot.
     *
     * @return array<int,array{col:string,label:string,type:string,format:string}>
     */
    private static function _metrics(array $columns, string $nameColumn, string $order): array
    {
        $numbers = [];
        foreach ($columns as $column) {
            if (!is_array($column) || empty($column['col'])) continue;
            $col = (string)$column['col'];
            if ($col === $nameColumn || in_array(strtolower($col),['class','g_mark','id','accountid','memb___id','mapnumber','ctlcode','online','connectstat'],true)) continue;
            $metric = ['col'=>$col, 'label'=>(string)($column['label'] ?? $col),
                'type'=>(string)($column['type'] ?? 'text'), 'format'=>(string)($column['format'] ?? '')];
            if ($metric['type'] === 'number') {
                $numbers[] = $metric;
            }
        }
        $primary = explode(',',$order)[0];
        foreach ($numbers as $metric) {
            if (preg_match('/(?<![a-zA-Z0-9_])'.preg_quote($metric['col'],'/').'(?![a-zA-Z0-9_])/i',$primary)) return [$metric];
        }
        return $numbers !== [] ? [$numbers[0]] : [];
    }

    /** Respect numeric formatting while bounding precision for compact rows. */
    private static function _format(array $row, array $metric): string
    {
        $value = $row[$metric['col']] ?? '';
        if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value)) return '';
        if ($metric['type'] === 'number') {
            if ($metric['format'] !== '') {
                $parts = explode(',', $metric['format']);
                return number_format((float)$value, max(0,min(2,(int)$parts[0])), substr($parts[1] ?? '.',0,1), substr($parts[2] ?? ',',0,1));
            }
            return number_format((float)$value);
        }
        return is_scalar($value) ? trim((string)$value) : '';
    }
}

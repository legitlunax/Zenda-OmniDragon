<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\DiscoveryEngine;
use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\CapabilityDetector;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\RankingPresets;
use WebEngine\Backend\Game\RankingSchema;

return static function(callable $check, callable $throws): void {
    $active = CapabilityRegistry::active();
    try {
        CapabilityRegistry::setActive(null);
        $root = dirname(__DIR__, 3);
        $snapshot = json_decode(file_get_contents((require $root.'/dev/fixtures/schema-review.php')()), true, 512, JSON_THROW_ON_ERROR);
        $tested = 0;
        foreach ($snapshot['databases'] as $database) {
            if (($database['status'] ?? '') !== 'readable' || $database['database_name'] === 'ZendaWeb') continue;
            $rows = $database['columns'];
            foreach ($rows as &$row) $row['database_name'] = $database['database_name'];
            unset($row);
            $catalog = (new DiscoveryEngine())->fromMetadata(['MuOnline'=>$rows]);
            $schema = (new SemanticMapper())->map($catalog);
            if (($schema['domains']['character']['status'] ?? '') !== 'matched') continue;
            CapabilityRegistry::setActive(new CapabilityRegistry((new CapabilityDetector())->detect($schema, $catalog)));
            $presets = RankingPresets::definitions([], $schema);
            $check(isset($presets['levels']), $database['database_name'].' supports its native character ranking.');
            foreach ($presets as $key => $preset) {
                $check(strpos($preset['from'], '['.$database['database_name'].'].') === 0, $database['database_name'].' '.$key.' uses its discovered database.');
                $sql = $preset['select'].' '.$preset['from'].' '.$preset['join'].' '.$preset['where'].' '.$preset['orderby'];
                preg_match_all('/\b(?:FROM|JOIN)\s+((?:\[[^\]]+\]\.)*\[([^\]]+)\])\s+(C|M|G|GM|GD|R)\b/i', 'FROM '.$preset['from'].' '.$preset['join'], $tables, PREG_SET_ORDER);
                foreach ($tables as $table) {
                    $check(isset($catalog['connections']['MuOnline']['tables'][$table[2]]), $key.' joins an existing table.');
                    preg_match_all('/\b'.preg_quote($table[3], '/').'\.\[([^\]]+)\]/', $sql, $fields);
                    foreach ($fields[1] as $field) $check(isset($catalog['connections']['MuOnline']['tables'][$table[2]]['columns'][$field]), $database['database_name'].' '.$key.' references existing '.$table[2].'.'.$field);
                }
            }
            if ($database['database_name'] === 'DarksTeam') {
                $check(strpos($presets['bloodcastle']['select'], 'R.[Point] AS [Score]') !== false, 'Legacy Point maps to the stable Score result.');
                $check(strpos($presets['devilsquare']['join'], 'R.[CharacterName] COLLATE DATABASE_DEFAULT') !== false, 'Legacy character identity and collation are mapped.');
            }
            if (isset($schema['events']['bloodcastle']) && !in_array('Score_semanal', $schema['events']['bloodcastle']['columns'], true)) $check(strpos($presets['bloodcastle']['select'], 'Score_semanal') === false, 'Weekly fields are omitted when absent.');
            ++$tested;
        }
        $check($tested >= 11, 'All saved game catalogs are exercised without connecting to SQL Server.');
        CapabilityRegistry::setActive(null);
        $native = RankingPresets::definitions([], []);
        $check(RankingSchema::adapt($native, []) === $native, 'No discovery retains profile-based fallback.');
        $column = static function(string $name): array { return ['status'=>'matched','column'=>$name]; };
        $character = ['status'=>'matched','connection'=>'MuOnline','database'=>'Game DB','schema'=>'players','table'=>'Character','columns'=>array_map($column, ['Name','Class','cLevel','MapNumber'])];
        $schema = ['domains'=>['character'=>$character], 'events'=>[
            'bloodcastle'=>['connection'=>'Me_MuOnline','database'=>'Events DB','schema'=>'scores','table'=>'EVENT_INFO_BC','columns'=>['CharacterName','Point']],
            'duel'=>['connection'=>'MuOnline','database'=>'Game DB','table'=>'RankingDuel','columns'=>['Name','WinScore']]
        ]];
        $presets = RankingSchema::adapt($native, $schema);
        $check($presets['bloodcastle']['from'] === '[Events DB].[scores].[EVENT_INFO_BC] R', 'Split event database and non-dbo schema are qualified.');
        $check(strpos($presets['bloodcastle']['join'], '[Game DB].[players].[Character] C') !== false, 'Split character join is qualified independently.');
        $check(!isset($presets['duel'], $presets['grandresets'], $presets['guilds']), 'Incomplete score and optional domains do not produce invalid queries.');
        $check(!isset($presets['resets']), 'Missing reset column does not become a fabricated zero ranking.');
        $check(isset($presets['onlineplayers']), 'Online ranking works with minimal character columns.');
        $legacy = ['slug'=>'level','query_type'=>'table','display_template'=>'character_simple','results_limit'=>25,'cache_ttl'=>300];
        foreach (['select','from','join','where','orderby'] as $part) $legacy['query_'.$part] = $native['levels'][$part];
        $legacy['query_select'] = 'C.[Name], C.[Class], C.[cLevel], C.[MapNumber]';
        $compatible = RankingPresets::compatibleDefinition($legacy, $schema);
        $check($compatible['query_from'] === '[Game DB].[players].[Character] C', 'Saved pre-alias level preset uses its discovered database and schema.');
        $check($compatible['slug'] === 'level' && $compatible['results_limit'] === 25 && $compatible['cache_ttl'] === 300, 'Compatibility retains administrator metadata and cache settings.');
        $check(RankingPresets::compatibleDefinition($compatible, $schema) === $compatible, 'Rechecking an adapted definition does not rewrite it again.');
        $reset = $legacy;
        foreach (['select','from','join','where','orderby'] as $part) $reset['query_'.$part] = $native['resets'][$part];
        $reset['query_select'] = 'C.[Name], C.[Class], C.[ResetCount], C.[cLevel], C.[MapNumber]';
        $check(RankingPresets::compatibleDefinition($reset, $schema) === null, 'Older reset preset is unavailable when the discovered reset column is absent.');
        $withResets = $schema;
        $withResets['domains']['character']['columns'][] = $column('ResetCount');
        $check(RankingPresets::compatibleDefinition($reset, $withResets)['query_from'] === '[Game DB].[players].[Character] C', 'Older reset preset is qualified when the real score column exists.');
        $custom = $legacy;
        $custom['query_where'] = 'C.[cLevel] > 100';
        $check(RankingPresets::compatibleDefinition($custom, $schema) === $custom, 'Custom filters are not mistaken for generated presets.');
        $custom = $legacy;
        $custom['query_select'] = 'C.[Name] AS PlayerName, C.[Class], C.[cLevel], C.[MapNumber]';
        $check(RankingPresets::compatibleDefinition($custom, $schema) === $custom, 'Custom result aliases are preserved.');
        $renamed = $schema;
        $renamed['constants'] = ['_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'HeroName','_CLMN_CHR_CLASS_'=>'HeroClass','_CLMN_CHR_LVL_'=>'Level','_CLMN_CHR_MAP_'=>'Map'];
        $renamed['domains']['character']['table'] = 'Heroes';
        $renamed['domains']['character']['columns'] = array_map($column, ['HeroName','HeroClass','Level','Map']);
        $mapped = RankingPresets::definitions([], $renamed);
        $check(isset($mapped['onlineplayers']) && strpos($mapped['onlineplayers']['select'], 'AS Name') !== false, 'Mapped online source fields retain stable renderer aliases.');
        $check(isset($mapped['levels'], $mapped['general']), 'Minimal mapped catalogs retain levels and the general builder.');
        unset($schema['events']['bloodcastle']['database']);
        $throws(static function() use ($native, $schema): void { RankingSchema::adapt($native, $schema); }, 'Cross-database location must be known.', DomainException::class);
    } finally {
        CapabilityRegistry::setActive($active);
    }
};
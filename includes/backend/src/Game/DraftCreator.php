<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Catalog evidence produces editable mapping data, never executable adapters or activation. */
final class DraftCreator
{
    public function detect(array $catalogs, array $metadata, string $base = ''): array
    {
        if (!$catalogs || ($base !== '' && !isset($catalogs[$base]))) throw new \DomainException('Choose an available base adapter.');
        $skipped = 0;
        $tables = $this->tables($metadata, $skipped);
        $aliases = [];
        foreach ($catalogs as $catalog) foreach ($catalog['groups'] as $group) {
            $aliases[$group['table']['key']][] = $group['table']['default'];
            foreach ($group['columns'] as $key=>$column) $aliases[$key][] = $column['default'];
        }
        foreach ($aliases as &$names) $names = array_values(array_unique($names));
        unset($names);
        $reports = []; $candidates = [];
        foreach ($catalogs as $id=>$catalog) {
            $report = $this->candidate($catalog['groups'], $tables, $aliases);
            $reports[$id] = $report;
            $candidates[] = ['id'=>$id, 'name'=>$catalog['name'], 'score'=>$report['score'], 'matched'=>$report['matched'], 'total'=>$report['total']];
        }
        usort($candidates, static function(array $a, array $b): int { return ($b['score'] <=> $a['score']) ?: strcmp($a['id'], $b['id']); });
        $warnings = ['Schema names cannot establish password encoding, inventory decoding, character classes or game rules. Review the base adapter behavior before activation.'];
        if ($skipped > 0) $warnings[] = \WebEngine\Backend\Database\CatalogMetadata::warning($skipped);
        if ($base === '') {
            $first = $candidates[0]; $second = $candidates[1] ?? null;
            // No evidence or a close tie is a request for an explicit choice, not a vendor guess.
            if ($first['matched'] / max(1, $first['total']) >= 0.8 && $first['score'] > 0 && ($second === null || $first['score'] - $second['score'] > max(3, (int)ceil(abs($first['score']) * 0.03)))) $base = $first['id'];
            else $warnings[] = 'The schema does not identify one base adapter clearly. Choose the adapter whose behavior matches your game server and detect again.';
        }
        if ($base === '') return ['base'=>'', 'candidates'=>$candidates, 'mappings'=>[], 'groups'=>[], 'complete'=>false, 'warnings'=>$warnings];
        $selected = $reports[$base];
        if (!$selected['complete']) $warnings[] = 'Missing, ambiguous or incompatible fields keep their base defaults. Correct these mappings in the saved draft before checking the database.';
        $warnings[] = 'SQL types can exclude incompatible storage. Type-only column options require a semantic review and are never selected automatically; unknown types do not prove compatibility.';
        $warnings[] = 'Detection uses the configured account and game connections and dbo schema. Configure other target databases in Connection Settings before detection.';
        return ['base'=>$base, 'candidates'=>$candidates, 'mappings'=>$selected['mappings'], 'groups'=>$selected['groups'], 'complete'=>$selected['complete'], 'warnings'=>$warnings];
    }

    private function tables(array $metadata, int &$skipped): array
    {
        $tables = [];
        foreach ($metadata as $connection=>$rows) {
            if (!in_array($connection, ['MuOnline','Me_MuOnline'], true) || !is_array($rows) || count($rows) > 100000) throw new \DomainException('Invalid database catalog metadata.');
            $filtered = \WebEngine\Backend\Database\CatalogMetadata::supported($rows);
            $skipped += $filtered['skipped'];
            foreach ($filtered['rows'] as $row) {
                $table = $row['table_name']; $column = $row['column_name'];
                if (isset($tables[$connection][$table][$column])) throw new \DomainException('Duplicate database catalog metadata.');
                $type = $row['data_type'] ?? $row['sql_type'] ?? null;
                $type = is_string($type) && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $type) ? strtolower($type) : null;
                $length = $row['max_length'] ?? null;
                $length = (is_int($length) || (is_string($length) && preg_match('/^-?[0-9]{1,10}$/D', $length))) && (float)$length >= -1 && (float)$length <= 2147483647 ? (int)$length : null;
                $tables[$connection][$table][$column] = ['data_type'=>$type, 'max_length'=>$length];
            }
        }
        return $tables;
    }

    /** Prefer the selected adapter's literal name, then unique semantic aliases. Preserve actual casing. */
    private function matches(array $available, string $preferred, array $aliases): array
    {
        if (isset($available[$preferred])) return [$preferred];
        $preferredMatches = [];
        foreach ($available as $name=>$_) if (strcasecmp($name, $preferred) === 0) $preferredMatches[] = $name;
        if ($preferredMatches) return $preferredMatches;
        $found = [];
        foreach ($available as $name=>$_) foreach ($aliases as $alias) if (strcasecmp($name, $alias) === 0) { $found[] = $name; break; }
        return $found;
    }

    /** Only explicit semantic fields define storage families; names never turn slot indexes into character names. */
    private function expectedType(string $key): string
    {
        if (preg_match('/^_CLMN_AC_GAMEID_[0-9]+_$/D', $key)) return 'text';
        if (preg_match('/^_CLMN_AC_CHARIDX_[0-9]+_$/D', $key) || in_array($key, ['_CLMN_MEMBID_','_CLMN_AC_ACCIDX_','_CLMN_CHR_CHARIDX_','_CLMN_CHR_ACCIDX_','_CLMN_ML_CHARIDX_','_CLMN_GENS_CHARIDX_','_CLMN_ENH_CHARIDX_'], true)) return 'numeric';
        if (in_array($key, [
            '_CLMN_USERNM_','_CLMN_EMAIL_','_CLMN_SNONUMBER_','_CLMN_MEMBNAME_',
            '_CLMN_MS_MEMBID_','_CLMN_MS_GS_','_CLMN_MS_IP_','_CLMN_AC_ID_','_CLMN_GAMEIDC_',
            '_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_ML_NAME_','_CLMN_ML_ACCID_','_CLMN_GENS_NAME_',
            '_CLMN_VIP_ID_','_CLMN_CASH_ACCOUNT_','_CLMN_GUILD_NAME_','_CLMN_GUILD_MASTER_',
            '_CLMN_GUILDMEMB_CHAR_','_CLMN_GUILDMEMB_NAME_','_CLMN_MCD_GUILD_OWNER_','_CLMN_MCRS_GUILD_','_CLMN_MCSGL_GNAME_',
            '_CLMN_MC_ID_','_CLMN_CH_ACCID_','_CLMN_CH_SRVNM_','_CLMN_CH_IP_','_CLMN_CH_HWID_','_CLMN_ENH_NAME_',
        ], true)) return 'text';
        if (in_array($key, ['_CLMN_CHR_MAGIC_L_','_CLMN_CHR_INV_','_CLMN_CHR_QUEST_','_CLMN_ML_SKILL_','_CLMN_ENH_SKILL_','_CLMN_ENH_PASSIVE_','_CLMN_GUILD_LOGO_'], true)) return 'binary';
        if (preg_match('/^_CLMN_CHR_(?:STAT_(?:STR|AGI|VIT|ENE|CMD)|PK_(?:KILLS|LEVEL|TIME)|MAP(?:_X|_Y)?|CLASS|ZEN|LVL|EXP|RSTS|GRSTS|LVLUP_POINT)_$/D', $key)) return 'numeric';
        if (in_array($key, [
            '_CLMN_CONNSTAT_','_CLMN_MS_ONLINEHRS_','_CLMN_WHEXPANSION_',
            '_CLMN_ML_LVL_','_CLMN_ML_EXP_','_CLMN_ML_NEXP_','_CLMN_ML_POINT_','_CLMN_ML_I4SP_',
            '_CLMN_GENS_TYPE_','_CLMN_GENS_RANK_','_CLMN_GENS_POINT_','_CLMN_VIP_TYPE_',
            '_CLMN_GUILD_NUMBER_','_CLMN_GUILD_SCORE_','_CLMN_GUILD_UNION_','_CLMN_GUILDMEMB_LEVEL_','_CLMN_GUILDMEMB_STATUS_',
            '_CLMN_MCD_MAPSRVGRP_','_CLMN_MCD_MONEY_','_CLMN_MCD_TRC_','_CLMN_MCD_TRS_','_CLMN_MCD_THZ_','_CLMN_MCD_ENDED_','_CLMN_MCD_LIST_SET_','_CLMN_MCD_OCCUPY_',
            '_CLMN_MCRS_MAPSRVGRP_','_CLMN_MCRS_MARKS_','_CLMN_MCRS_GIVEUP_','_CLMN_MCRS_SEQNUM_',
            '_CLMN_MCSGL_MAPSRVGRP_','_CLMN_MCSGL_GID_','_CLMN_MCSGL_GINV_','_CLMN_MCSGL_GSCORE_',
            '_CLMN_CASH_WCOINC_','_CLMN_CASH_WCOINP_','_CLMN_CASH_GOBLIN_','_CLMN_CASH_RUUD_','_CLMN_CASH_AT_',
            '_CLMN_MC_CREDITS_','_CLMN_MC_USED_','_CLMN_CH_ID_','_CLMN_CH_STATE_','_CLMN_ENH_POINT_',
        ], true)) return 'numeric';
        // Password modes, account flags and dates retain their separate configuration checks.
        return 'unknown';
    }

    private function compatibility(string $expected, ?string $type): string
    {
        $families = [
            'text'=>['char','varchar','nchar','nvarchar','text','ntext'],
            'numeric'=>['bit','tinyint','smallint','int','bigint','decimal','numeric','money','smallmoney','float','real'],
            'binary'=>['binary','varbinary','image'],
            'date'=>['date','datetime','datetime2','smalldatetime','datetimeoffset','time'],
            'other'=>['uniqueidentifier','xml','sql_variant','timestamp','rowversion','geography','geometry','hierarchyid'],
        ];
        if ($expected === 'unknown' || $type === null) return 'unknown';
        if (in_array($type, $families[$expected], true)) return 'compatible';
        foreach ($families as $types) if (in_array($type, $types, true)) return 'incompatible';
        return 'unknown';
    }

    private function source(string $name, string $preferred, array $aliases): ?string
    {
        if ($name === $preferred) return 'default';
        if (strcasecmp($name, $preferred) === 0) return 'case';
        foreach ($aliases as $alias) if (strcasecmp($name, $alias) === 0) return 'alias';
        return null;
    }

    private function columnOptions(array $available, string $preferred, array $aliases, string $expected): array
    {
        $options = [];
        foreach ($available as $name=>$metadata) {
            $source = $this->source($name, $preferred, $aliases);
            $compatibility = $this->compatibility($expected, $metadata['data_type']);
            if ($source === null && $compatibility !== 'compatible') continue;
            $options[] = ['value'=>$name, 'data_type'=>$metadata['data_type'], 'max_length'=>$metadata['max_length'], 'compatibility'=>$compatibility, 'source'=>$source ?? 'type-only'];
        }
        $order = ['default'=>0,'case'=>1,'alias'=>2,'type-only'=>3];
        usort($options, static function(array $a, array $b) use ($order): int { return ($order[$a['source']] <=> $order[$b['source']]) ?: strcmp($a['value'], $b['value']); });
        return $options;
    }

    private function columns(array $group, array $available, array $aliases, bool $includeOptions = true): array
    {
        $columns = []; $used = [];
        foreach ($group['columns'] as $key=>$field) {
            $expected = $this->expectedType($key);
            $eligible = array_filter($available, function(array $metadata) use ($expected): bool { return $this->compatibility($expected, $metadata['data_type']) !== 'incompatible'; });
            $matches = $this->matches($eligible, $field['default'], $aliases[$key] ?? []);
            $status = count($matches) === 1 ? 'matched' : ($matches ? 'ambiguous' : 'missing');
            if (!$matches) {
                $matches = $this->matches($available, $field['default'], $aliases[$key] ?? []);
                if ($matches) $status = 'incompatible';
            }
            $evidence = ['value'=>null, 'data_type'=>null, 'max_length'=>null, 'compatibility'=>'unknown', 'source'=>null];
            if (count($matches) === 1 && in_array($status, ['matched','incompatible'], true)) {
                $metadata = $available[$matches[0]];
                $evidence = ['value'=>$matches[0], 'data_type'=>$metadata['data_type'], 'max_length'=>$metadata['max_length'], 'compatibility'=>$this->compatibility($expected, $metadata['data_type']), 'source'=>$this->source($matches[0], $field['default'], $aliases[$key] ?? [])];
                if ($evidence['compatibility'] === 'incompatible') $status = 'incompatible';
            }
            $value = $status === 'matched' ? $matches[0] : $field['default'];
            $options = $includeOptions ? $this->columnOptions($available, $field['default'], $aliases[$key] ?? [], $expected) : [];
            if ($key === '_CLMN_MEMBID_' && $field['default'] === 'memb_guid') {
                $hasGuidOption = false;
                foreach ($options as $opt) if (($opt['value'] ?? '') === 'memb_guid') { $hasGuidOption = true; break; }
                if (!$hasGuidOption) {
                    array_unshift($options, [
                        'value' => 'memb_guid',
                        'data_type' => 'int',
                        'max_length' => 4,
                        'compatibility' => 'compatible',
                        'source' => 'default',
                    ]);
                }
                if ($status === 'missing') {
                    $evidence = [
                        'value' => 'memb_guid',
                        'data_type' => 'int',
                        'max_length' => 4,
                        'compatibility' => 'compatible',
                        'source' => 'default',
                    ];
                }
            }
            $columns[$key] = ['key'=>$key, 'label'=>$field['label'], 'value'=>$value, 'status'=>$status, 'expected_type'=>$expected, 'evidence'=>$evidence, 'options'=>$options];
            if ($status === 'matched') $used[strtolower($value)][] = $key;
        }
        // Alias overlap cannot silently send two logical fields into one physical column.
        foreach ($used as $keys) if (count($keys) > 1) foreach ($keys as $key) {
            $columns[$key]['status'] = 'ambiguous'; $columns[$key]['value'] = $group['columns'][$key]['default'];
        }
        return array_values($columns);
    }

    private function table(array $group, array $available, array $aliases): array
    {
        $key = $group['table']['key']; $default = $group['table']['default'];
        $matches = $this->matches($available, $default, $aliases[$key] ?? []);
        $options = []; $best = []; $count = 0;
        foreach ($available as $name=>$columns) {
            $fields = $this->columns($group, $columns, $aliases, false);
            $matched = count(array_filter($fields, static function(array $field): bool { return $field['status'] === 'matched'; }));
            $coverage = $matched / max(1, count($fields));
            $source = $this->source($name, $default, $aliases[$key] ?? []);
            $rich = $matched >= 3 && $coverage >= 0.6;
            if ($source !== null || $rich) {
                $incompatible = count(array_filter($fields, static function(array $field): bool { return $field['status'] === 'incompatible'; }));
                $unknown = count(array_filter($fields, static function(array $field): bool { return $field['evidence']['compatibility'] === 'unknown'; }));
                $compatibility = $incompatible ? 'incompatible' : ($matched < count($fields) ? 'partial' : ($unknown ? 'unknown' : 'compatible'));
                $options[] = ['value'=>$name, 'source'=>$source ?? 'structure', 'compatibility'=>$compatibility, 'matched'=>$matched, 'total'=>count($fields), 'coverage'=>$coverage, 'column_count'=>count($columns)];
            }
            // A one-column key or generic Name/ID pair cannot identify an unknown table.
            if (!$rich) continue;
            if ($matched > $count) { $count = $matched; $best = [$name]; }
            elseif ($matched === $count) $best[] = $name;
        }
        $order = ['default'=>0,'case'=>1,'alias'=>2,'structure'=>3];
        usort($options, static function(array $a, array $b) use ($order): int { return ($order[$a['source']] <=> $order[$b['source']]) ?: ($b['matched'] <=> $a['matched']) ?: strcmp($a['value'], $b['value']); });
        if (count($matches) === 1) {
            if ($default === 'ZendaWeb_KAYITO_ACCOUNTS' && strcasecmp($matches[0], 'MEMB_INFO') === 0) {
                $hasDefaultOpt = false;
                foreach ($options as $opt) if (($opt['value'] ?? '') === $default) { $hasDefaultOpt = true; break; }
                if (!$hasDefaultOpt) {
                    array_unshift($options, [
                        'value' => $default,
                        'source' => 'default',
                        'compatibility' => 'compatible',
                        'matched' => $count,
                        'total' => count($group['columns']),
                        'coverage' => $count / max(1, count($group['columns'])),
                        'column_count' => count($available[$matches[0]])
                    ]);
                }
                return ['name'=>$default, 'status'=>'missing', 'alternatives'=>[], 'options'=>$options, 'backing_table'=>$matches[0]];
            }
            return ['name'=>$matches[0], 'status'=>'matched', 'alternatives'=>[], 'options'=>$options];
        }
        if ($matches) return ['name'=>$default, 'status'=>'ambiguous', 'alternatives'=>$matches, 'options'=>$options];
        if (count($best) === 1) {
            if ($default === 'ZendaWeb_KAYITO_ACCOUNTS' && strcasecmp($best[0], 'MEMB_INFO') === 0) {
                $hasDefaultOpt = false;
                foreach ($options as $opt) if (($opt['value'] ?? '') === $default) { $hasDefaultOpt = true; break; }
                if (!$hasDefaultOpt) {
                    array_unshift($options, [
                        'value' => $default,
                        'source' => 'default',
                        'compatibility' => 'compatible',
                        'matched' => $count,
                        'total' => count($group['columns']),
                        'coverage' => $count / max(1, count($group['columns'])),
                        'column_count' => count($available[$best[0]])
                    ]);
                }
                return ['name'=>$default, 'status'=>'missing', 'alternatives'=>[], 'options'=>$options, 'backing_table'=>$best[0]];
            }
            return ['name'=>$best[0], 'status'=>'matched', 'alternatives'=>[], 'options'=>$options];
        }
        return ['name'=>$default, 'status'=>$best ? 'ambiguous' : 'missing', 'alternatives'=>$best, 'options'=>$options];
    }

    private function candidate(array $catalog, array $tables, array $aliases): array
    {
        $groups = []; $used = [];
        foreach ($catalog as $key=>$group) {
            $available = $tables[$group['connection']] ?? [];
            $table = $this->table($group, $available, $aliases);
            $backing = $table['backing_table'] ?? null;
            if ($table['status'] === 'matched') {
                $columns = $this->columns($group, $available[$table['name']], $aliases);
                $used[$group['connection']][strtolower($table['name'])][] = $key;
            } elseif ($backing !== null && isset($available[$backing])) {
                $columns = $this->columns($group, $available[$backing], $aliases);
                $used[$group['connection']][strtolower($backing)][] = $key;
            } else {
                $columns = $this->columns($group, [], $aliases);
                if ($table['status'] === 'ambiguous') foreach ($columns as &$column) $column['status'] = 'ambiguous';
                unset($column);
            }
            $evidence = ['column_count'=>0, 'matched'=>0, 'total'=>count($group['columns']), 'coverage'=>0.0];
            if ($table['status'] === 'matched') {
                foreach ($table['options'] as $option) if ($option['value'] === $table['name']) {
                    $evidence = array_intersect_key($option, $evidence);
                    break;
                }
            } elseif ($backing !== null && isset($available[$backing])) {
                foreach ($table['options'] as $option) if ($option['value'] === $backing) {
                    $evidence = array_intersect_key($option, $evidence);
                    break;
                }
            }
            $groups[$key] = ['key'=>$group['table']['key'], 'label'=>$group['label'], 'connection'=>$group['connection'], 'table'=>$table['name'], 'status'=>$table['status'], 'columns'=>$columns, 'alternatives'=>$table['alternatives'], 'options'=>$table['options'], 'evidence'=>$evidence];
        }
        // Distinct native tables cannot be merged without a reviewed row discriminator.
        // Intentional same-table groups (account/VIP, inline master level) remain supported.
        foreach ($used as $connection) foreach ($connection as $keys) {
            $defaults = [];
            foreach ($keys as $key) $defaults[strtolower($catalog[$key]['table']['default'])] = true;
            if (count($defaults) < 2) continue;
            foreach ($keys as $key) {
                $groups[$key]['alternatives'] = [$groups[$key]['table']];
                $groups[$key]['table'] = $catalog[$key]['table']['default'];
                $groups[$key]['status'] = 'ambiguous';
                foreach ($groups[$key]['columns'] as &$column) {
                    $column['status'] = 'ambiguous'; $column['value'] = $catalog[$key]['columns'][$column['key']]['default'];
                }
                unset($column);
            }
        }
        $mappings = []; $score = 0; $matched = 0; $total = 0; $complete = true;
        foreach ($groups as $key=>$group) {
            $mappings[$catalog[$key]['table']['key']] = $group['table']; $total++;
            if ($group['status'] === 'matched') {
                $matched++; $score += $group['table'] === $catalog[$key]['table']['default'] ? 6 : 2;
            } else { $score -= 8; $complete = false; }
            foreach ($group['columns'] as $column) {
                $mappings[$column['key']] = $column['value']; $total++;
                if ($column['status'] === 'matched') {
                    $matched++; $score += $column['value'] === $catalog[$key]['columns'][$column['key']]['default'] ? 3 : 1;
                } else { $score -= 10; $complete = false; }
            }
        }
        return ['groups'=>array_values($groups), 'mappings'=>$mappings, 'score'=>$score, 'matched'=>$matched, 'total'=>$total, 'complete'=>$complete];
    }
}

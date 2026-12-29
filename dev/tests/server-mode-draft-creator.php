<?php
declare(strict_types=1);
/** Catalog-only draft discovery; no SQL, CMS bootstrap, installed config, HTTP or subprocesses. */
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if(count($argv) !== 1) throw new RuntimeException('This offline fixture takes no arguments.');
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\DraftCreator;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
function draftCreatorCheck(bool $condition, string $label): void {
    global $checks;
    if(!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function draftCreatorReject(callable $operation, string $label): void {
    try { $operation(); } catch(DomainException $expected) { draftCreatorCheck(true, $label); return; }
    throw new RuntimeException('FAIL: '.$label.' did not reject the operation.');
}
function draftCreatorGroup(string $tableKey, string $table, array $columns, string $connection = 'MuOnline'): array {
    $fields = [];
    foreach($columns as $key=>$value) $fields[$key] = ['label'=>$key, 'default'=>$value, 'value'=>$value];
    return ['label'=>$tableKey, 'connection'=>$connection, 'table'=>['key'=>$tableKey, 'default'=>$table, 'value'=>$table], 'columns'=>$fields];
}
function draftCreatorRows(string $table, array $columns): array {
    return array_map(static function(string $column) use ($table): array {
        return ['table_name'=>$table, 'column_name'=>$column];
    }, $columns);
}
function draftCreatorHasStatus(array $result, string $status): bool {
    foreach($result['groups'] as $group) {
        if(($group['status'] ?? null) === $status) return true;
        foreach($group['columns'] ?? [] as $column) if(($column['status'] ?? null) === $status) return true;
    }
    return false;
}
function draftCreatorField(array $result, string $key): array {
    foreach($result['groups'] as $group) foreach($group['columns'] as $column) if($column['key'] === $key) return $column;
    throw new RuntimeException('Missing discovery field: '.$key);
}
function draftCreatorOption(array $options, string $value): array {
    foreach($options as $option) if($option['value'] === $value) return $option;
    throw new RuntimeException('Missing discovery option: '.$value);
}

$alphaColumns = ['_CLMN_CHR_NAME_'=>'Name', '_CLMN_CHR_ACCID_'=>'AccountID', '_CLMN_CHR_LVL_'=>'cLevel', '_CLMN_CHR_ZEN_'=>'Money'];
$betaColumns = ['_CLMN_CHR_NAME_'=>'HeroName', '_CLMN_CHR_ACCID_'=>'UserName', '_CLMN_CHR_LVL_'=>'Level', '_CLMN_CHR_ZEN_'=>'Zen'];
$catalogs = [
    'alpha'=>['name'=>'Alpha', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', $alphaColumns)]],
    'beta'=>['name'=>'Beta', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Hero', $betaColumns)]],
];
$creator = new DraftCreator();
$native = ['MuOnline'=>draftCreatorRows('Character', array_values($alphaColumns))];
$nativeBefore = $native;
$nativeResult = $creator->detect($catalogs, $native, 'alpha');
foreach(['base','candidates','mappings','groups','complete','warnings'] as $key) draftCreatorCheck(array_key_exists($key, $nativeResult), 'Discovery includes '.$key.'.');
draftCreatorCheck($nativeResult['base'] === 'alpha' && $nativeResult['complete'], 'Selected exact native catalog is complete.');
draftCreatorCheck($nativeResult['mappings']['_TBL_CHR_'] === 'Character' && $nativeResult['mappings']['_CLMN_CHR_NAME_'] === 'Name', 'Resolved mappings include default table and column values.');
draftCreatorCheck($native === $nativeBefore, 'Discovery leaves supplied metadata unchanged.');
draftCreatorCheck($nativeResult['groups'][0]['key'] === '_TBL_CHR_' && $nativeResult['groups'][0]['evidence']['column_count'] === 4, 'Each table report identifies its mapping key and actual column evidence.');
draftCreatorCheck(draftCreatorField($nativeResult, '_CLMN_CHR_NAME_')['evidence']['compatibility'] === 'unknown', 'Names-only metadata leaves storage compatibility unknown.');
$auto = $creator->detect($catalogs, $native);
draftCreatorCheck($auto['base'] === 'alpha', 'Exact native names outrank cross-catalog aliases for automatic base choice.');
draftCreatorCheck(count($auto['candidates']) === 2, 'Discovery reports all base candidates for review.');
$largerCatalog = ['name'=>'Larger', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', $alphaColumns + ['_CLMN_EXTRA_'=>'UnverifiedExtra'])]];
$smallerComplete = $creator->detect(['alpha'=>$catalogs['alpha'], 'larger'=>$largerCatalog], $native);
draftCreatorCheck($smallerComplete['base'] === 'alpha' && $smallerComplete['complete'], 'A complete smaller catalog outranks a slightly larger incomplete catalog.');
$emptyEvidence = $creator->detect($catalogs, ['MuOnline'=>[], 'Me_MuOnline'=>[]]);
draftCreatorCheck($emptyEvidence['base'] === '' && !$emptyEvidence['complete'], 'Empty metadata cannot select a behavior base.');
$manyColumns = [];
for($index = 1; $index <= 16; ++$index) $manyColumns['_CLMN_TEST_'.$index.'_'] = 'Field'.$index;
$lowEvidenceCatalog = ['large'=>['name'=>'Large', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', $manyColumns)]]];
$lowEvidence = $creator->detect($lowEvidenceCatalog, ['MuOnline'=>draftCreatorRows('Character', array_slice(array_values($manyColumns), 0, 12))]);
draftCreatorCheck($lowEvidence['candidates'][0]['score'] > 0 && $lowEvidence['candidates'][0]['matched'] / $lowEvidence['candidates'][0]['total'] < 0.8, 'Low-evidence fixture has a positive unique score but less than eighty percent coverage.');
draftCreatorCheck($lowEvidence['base'] === '' && !$lowEvidence['complete'], 'A unique positive candidate below eighty percent coverage still needs an explicit base choice.');

$aliases = ['MuOnline'=>draftCreatorRows('Hero', array_values($betaColumns))];
$aliasResult = $creator->detect($catalogs, $aliases, 'alpha');
draftCreatorCheck($aliasResult['complete'] && $aliasResult['base'] === 'alpha', 'Known semantic aliases adapt the selected behavior base.');
draftCreatorCheck($aliasResult['mappings']['_TBL_CHR_'] === 'Hero', 'Known table alias is detected.');
foreach($betaColumns as $key=>$value) draftCreatorCheck($aliasResult['mappings'][$key] === $value, 'Known column alias maps its own logical field: '.$key.'.');
$both = ['MuOnline'=>array_merge($native['MuOnline'], $aliases['MuOnline'], draftCreatorRows('Character', ['HeroName','UserName','Level','Zen']))];
$preferred = $creator->detect($catalogs, $both, 'alpha');
draftCreatorCheck($preferred['mappings']['_TBL_CHR_'] === 'Character' && $preferred['mappings']['_CLMN_CHR_NAME_'] === 'Name', 'Selected default table and column win when aliases also exist.');

$renamed = ['MuOnline'=>draftCreatorRows('CustomHeroes', array_values($alphaColumns))];
$renamedResult = $creator->detect($catalogs, $renamed, 'alpha');
draftCreatorCheck($renamedResult['complete'] && $renamedResult['mappings']['_TBL_CHR_'] === 'CustomHeroes', 'A unique rich table signature supports an unknown table name.');
$partial = ['MuOnline'=>draftCreatorRows('CustomHeroes', ['Name','AccountID','cLevel'])];
$partialResult = $creator->detect($catalogs, $partial, 'alpha');
draftCreatorCheck(!$partialResult['complete'] && $partialResult['mappings']['_TBL_CHR_'] === 'CustomHeroes', 'Three columns and sufficient coverage locate a table while retaining missing fields.');
draftCreatorCheck($partialResult['mappings']['_CLMN_CHR_ZEN_'] === 'Money', 'A missing field retains its default for manual correction.');
$weak = $creator->detect($catalogs, ['MuOnline'=>draftCreatorRows('SparseHeroes', ['Name','AccountID'])], 'alpha');
draftCreatorCheck(!$weak['complete'] && $weak['mappings']['_TBL_CHR_'] === 'Character', 'Two generic columns do not establish a renamed table.');
$wideColumns = $alphaColumns + ['_CLMN_CHR_CLASS_'=>'Class','_CLMN_CHR_MAP_'=>'MapNumber'];
$wideCatalog = ['wide'=>['name'=>'Wide', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', $wideColumns)]]];
$lowCoverage = $creator->detect($wideCatalog, ['MuOnline'=>draftCreatorRows('SparseHeroes', ['Name','AccountID','cLevel'])], 'wide');
draftCreatorCheck(!$lowCoverage['complete'] && $lowCoverage['mappings']['_TBL_CHR_'] === 'Character', 'Three columns below sixty percent coverage do not establish a renamed table.');
$twoRenamed = ['MuOnline'=>array_merge($renamed['MuOnline'], draftCreatorRows('ArchivedHeroes', array_values($alphaColumns)))];
$ambiguous = $creator->detect($catalogs, $twoRenamed, 'alpha');
draftCreatorCheck(!$ambiguous['complete'] && $ambiguous['mappings']['_TBL_CHR_'] === 'Character', 'Equal rich table signatures are not guessed.');
draftCreatorCheck(draftCreatorHasStatus($ambiguous, 'ambiguous'), 'Ambiguous table discovery is visible in group status.');
$unknownColumns = ['MuOnline'=>draftCreatorRows('Character', ['UnrelatedName','UnrelatedOwner','UnrelatedLevel','UnrelatedBalance'])];
$unknownResult = $creator->detect($catalogs, $unknownColumns, 'alpha');
draftCreatorCheck(!$unknownResult['complete'] && $unknownResult['mappings']['_CLMN_CHR_NAME_'] === 'Name', 'Arbitrary renamed columns are not inferred from order or types.');

$caseRows = ['MuOnline'=>draftCreatorRows('cHaRaCtEr', ['nAmE','aCcOuNtId','cLeVeL','mOnEy'])];
$caseResult = $creator->detect($catalogs, $caseRows, 'alpha');
draftCreatorCheck($caseResult['complete'] && $caseResult['mappings']['_TBL_CHR_'] === 'cHaRaCtEr' && $caseResult['mappings']['_CLMN_CHR_NAME_'] === 'nAmE', 'Case-insensitive lookup preserves actual catalog identifier spelling.');
draftCreatorCheck(draftCreatorOption($caseResult['groups'][0]['options'], 'cHaRaCtEr')['source'] === 'case', 'Table options retain actual case and naming evidence.');
$caseClash = ['MuOnline'=>array_merge(draftCreatorRows('CHARACTER', array_values($alphaColumns)), draftCreatorRows('character', array_values($alphaColumns)))];
$caseClashResult = $creator->detect($catalogs, $caseClash, 'alpha');
draftCreatorCheck(!$caseClashResult['complete'] && draftCreatorHasStatus($caseClashResult, 'ambiguous'), 'Case-distinct tables remain ambiguous without an exact default match.');
$columnCaseClash = ['MuOnline'=>draftCreatorRows('Character', ['NAME','name','AccountID','cLevel','Money'])];
$columnCaseResult = $creator->detect($catalogs, $columnCaseClash, 'alpha');
draftCreatorCheck(!$columnCaseResult['complete'] && draftCreatorHasStatus($columnCaseResult, 'ambiguous'), 'Case-distinct matching columns remain ambiguous without an exact default match.');

$gamma = ['name'=>'Gamma', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Heroes', ['_CLMN_CHR_NAME_'=>'PlayerName'] + array_slice($alphaColumns, 1, null, true))]];
$threeCatalogs = $catalogs + ['gamma'=>$gamma];
$twoColumnAliases = ['MuOnline'=>draftCreatorRows('Character', ['HeroName','PlayerName','AccountID','cLevel','Money'])];
$twoAliasResult = $creator->detect($threeCatalogs, $twoColumnAliases, 'alpha');
draftCreatorCheck(!$twoAliasResult['complete'] && $twoAliasResult['mappings']['_CLMN_CHR_NAME_'] === 'Name', 'Two known aliases for one missing default require review.');
draftCreatorCheck(count(draftCreatorField($twoAliasResult, '_CLMN_CHR_NAME_')['options']) === 2, 'Ambiguous semantic aliases remain available as explicit column choices.');
$typedRows = ['MuOnline'=>[
    ['table_name'=>'Character','column_name'=>'Name','data_type'=>'varchar','max_length'=>'10'],
    ['table_name'=>'Character','column_name'=>'AccountID','data_type'=>'nvarchar','max_length'=>10],
    ['table_name'=>'Character','column_name'=>'cLevel','data_type'=>'int','max_length'=>4],
    ['table_name'=>'Character','column_name'=>'Money','data_type'=>'bigint','max_length'=>8],
    ['table_name'=>'Character','column_name'=>'AlternateBalance','data_type'=>'decimal','max_length'=>9],
]];
$typedReport = $creator->detect($catalogs, $typedRows, 'alpha');
draftCreatorCheck($typedReport['complete'], 'Known text identifiers and numeric gameplay fields retain compatible mappings.');
$nameEvidence = draftCreatorField($typedReport, '_CLMN_CHR_NAME_')['evidence'];
draftCreatorCheck($nameEvidence['value'] === 'Name' && $nameEvidence['data_type'] === 'varchar' && $nameEvidence['max_length'] === 10 && $nameEvidence['compatibility'] === 'compatible', 'Matched field evidence contains actual SQL type and normalized width.');
$balanceField = draftCreatorField($typedReport, '_CLMN_CHR_ZEN_');
$balanceOption = draftCreatorOption($balanceField['options'], 'AlternateBalance');
draftCreatorCheck($balanceOption['source'] === 'type-only' && $balanceOption['compatibility'] === 'compatible' && $balanceField['value'] === 'Money', 'Compatible type-only options are visible without replacing the known semantic match.');
$badNumeric = $typedRows;
$badNumeric['MuOnline'][3]['data_type'] = 'varchar';
$badNumericReport = $creator->detect($catalogs, $badNumeric, 'alpha');
draftCreatorCheck(!$badNumericReport['complete'] && draftCreatorField($badNumericReport, '_CLMN_CHR_ZEN_')['status'] === 'incompatible', 'A known numeric balance stored as text is rejected.');
draftCreatorCheck(draftCreatorField($badNumericReport, '_CLMN_CHR_ZEN_')['value'] === 'Money' && draftCreatorOption(draftCreatorField($badNumericReport, '_CLMN_CHR_ZEN_')['options'], 'Money')['compatibility'] === 'incompatible', 'An incompatible default remains marked for review while compatible alternatives stay manual.');
$badName = $typedRows;
$badName['MuOnline'][0]['data_type'] = 'bigint';
draftCreatorCheck(!$creator->detect($catalogs, $badName, 'alpha')['complete'], 'A numeric column cannot represent a character name merely because its name matches.');
$compatibleAliasRows = $badName;
$compatibleAliasRows['MuOnline'][] = ['table_name'=>'Character','column_name'=>'HeroName','data_type'=>'varchar','max_length'=>10];
$compatibleAliasReport = $creator->detect($catalogs, $compatibleAliasRows, 'alpha');
draftCreatorCheck($compatibleAliasReport['complete'] && $compatibleAliasReport['mappings']['_CLMN_CHR_NAME_'] === 'HeroName', 'A unique compatible semantic alias replaces a storage-incompatible default.');
draftCreatorCheck(draftCreatorField($compatibleAliasReport, '_CLMN_CHR_NAME_')['evidence']['source'] === 'alias' && draftCreatorOption(draftCreatorField($compatibleAliasReport, '_CLMN_CHR_NAME_')['options'], 'Name')['compatibility'] === 'incompatible', 'Alias selection retains rejected default evidence among the review options.');
$compatibleAliasRows['MuOnline'][] = ['table_name'=>'Character','column_name'=>'PlayerName','data_type'=>'varchar','max_length'=>10];
$twoTypedAliases = $creator->detect($threeCatalogs, $compatibleAliasRows, 'alpha');
draftCreatorCheck(!$twoTypedAliases['complete'] && draftCreatorField($twoTypedAliases, '_CLMN_CHR_NAME_')['status'] === 'ambiguous', 'Two compatible semantic aliases remain ambiguous after excluding an incompatible default.');
$compatibleAliasRows['MuOnline'][0]['data_type'] = 'varchar';
draftCreatorCheck($creator->detect($threeCatalogs, $compatibleAliasRows, 'alpha')['mappings']['_CLMN_CHR_NAME_'] === 'Name', 'A compatible exact default retains preference over compatible aliases.');
$unknownType = $typedRows;
$unknownType['MuOnline'][0]['data_type'] = 'CustomNameType';
$unknownTypeReport = $creator->detect($catalogs, $unknownType, 'alpha');
draftCreatorCheck($unknownTypeReport['complete'] && draftCreatorField($unknownTypeReport, '_CLMN_CHR_NAME_')['evidence']['compatibility'] === 'unknown', 'An unfamiliar SQL alias type remains unknown rather than inventing its storage semantics.');
$missingName = $typedRows;
$missingName['MuOnline'][0]['column_name'] = 'UnrelatedPlayerName';
$missingNameReport = $creator->detect($catalogs, $missingName, 'alpha');
draftCreatorCheck(!$missingNameReport['complete'] && draftCreatorField($missingNameReport, '_CLMN_CHR_NAME_')['value'] === 'Name', 'Matching storage types cannot automatically invent an arbitrary renamed character-name field.');
draftCreatorCheck(draftCreatorOption(draftCreatorField($missingNameReport, '_CLMN_CHR_NAME_')['options'], 'UnrelatedPlayerName')['source'] === 'type-only', 'An otherwise compatible unknown name appears only as a type-only review option.');
$binaryCatalog = ['binary'=>['name'=>'Binary layout', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', ['_CLMN_CHR_INV_'=>'Inventory','_CLMN_CHR_MAGIC_L_'=>'Skills','_CLMN_CHR_QUEST_'=>'Quest'])]]];
$binaryRows = ['MuOnline'=>[
    ['table_name'=>'Character','column_name'=>'Inventory','data_type'=>'varbinary','max_length'=>3776],
    ['table_name'=>'Character','column_name'=>'Skills','data_type'=>'binary','max_length'=>180],
    ['table_name'=>'Character','column_name'=>'Quest','data_type'=>'image','max_length'=>16],
]];
draftCreatorCheck($creator->detect($binaryCatalog, $binaryRows, 'binary')['complete'], 'Native binary inventory, skills and quest storage remain compatible without guessing a decoder.');
$binaryRows['MuOnline'][0]['data_type'] = 'varchar';
draftCreatorCheck(!$creator->detect($binaryCatalog, $binaryRows, 'binary')['complete'], 'Text inventory storage is incompatible with a binary gameplay mapping.');
$slotCatalog = ['slots'=>['name'=>'Names and stable indexes', 'groups'=>['_TBL_AC_'=>draftCreatorGroup('_TBL_AC_', 'AccountCharacter', ['_CLMN_AC_GAMEID_1_'=>'GameID1','_CLMN_AC_CHARIDX_1_'=>'CharacterIndex_1'])]]];
$slotRows = ['MuOnline'=>[
    ['table_name'=>'AccountCharacter','column_name'=>'GameID1','data_type'=>'varchar','max_length'=>10],
    ['table_name'=>'AccountCharacter','column_name'=>'CharacterIndex_1','data_type'=>'bigint','max_length'=>8],
]];
draftCreatorCheck($creator->detect($slotCatalog, $slotRows, 'slots')['complete'], 'Character-name slots and stable numeric slot indexes retain distinct storage roles.');
$slotRows['MuOnline'][0]['data_type'] = 'bigint';
$badSlot = $creator->detect($slotCatalog, $slotRows, 'slots');
draftCreatorCheck(!$badSlot['complete'] && draftCreatorField($badSlot, '_CLMN_AC_GAMEID_1_')['status'] === 'incompatible', 'A numeric slot index is never treated as a character-name slot.');
$slotRows['MuOnline'][1]['data_type'] = 'varchar';
draftCreatorCheck(draftCreatorField($creator->detect($slotCatalog, $slotRows, 'slots'), '_CLMN_AC_CHARIDX_1_')['status'] === 'incompatible', 'A text slot cannot substitute for a stable character index.');
$collidingCatalog = ['collision'=>['name'=>'Collision', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'Character', ['_CLMN_CHR_NAME_'=>'Player', '_CLMN_CHR_ACCID_'=>'Owner'])]]];
$collisionAlias = ['name'=>'Alias', 'groups'=>['_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'OtherCharacter', ['_CLMN_CHR_NAME_'=>'Shared', '_CLMN_CHR_ACCID_'=>'Shared'])]];
$collisionResult = $creator->detect($collidingCatalog + ['alias'=>$collisionAlias], ['MuOnline'=>draftCreatorRows('Character', ['Shared'])], 'collision');
draftCreatorCheck(!$collisionResult['complete'], 'One physical column cannot satisfy two logical fields through overlapping aliases.');
$registrationFields = ['_CLMN_MCRS_GUILD_'=>'RegGuild', '_CLMN_MCRS_MARKS_'=>'RegMarks', '_CLMN_MCRS_MAPSRVGRP_'=>'RegGroup'];
$guildListFields = ['_CLMN_MCSGL_GNAME_'=>'SiegeGuild', '_CLMN_MCSGL_GSCORE_'=>'GuildScore', '_CLMN_MCSGL_MAPSRVGRP_'=>'SiegeGroup'];
$separateTables = ['siege'=>['name'=>'Separate siege tables', 'groups'=>[
    '_TBL_MUCASTLE_RS_'=>draftCreatorGroup('_TBL_MUCASTLE_RS_', 'NativeRegistration', $registrationFields),
    '_TBL_MUCASTLE_SGL_'=>draftCreatorGroup('_TBL_MUCASTLE_SGL_', 'NativeGuildList', $guildListFields),
]]];
$mergedTables = $creator->detect($separateTables, ['MuOnline'=>draftCreatorRows('CombinedSiege', array_merge(array_values($registrationFields), array_values($guildListFields)))], 'siege');
draftCreatorCheck(!$mergedTables['complete'] && count(array_filter($mergedTables['groups'], static function(array $group): bool { return $group['status'] === 'ambiguous'; })) === 2, 'Distinct logical tables cannot collapse into one matching physical table.');
draftCreatorCheck($mergedTables['mappings']['_TBL_MUCASTLE_RS_'] === 'NativeRegistration' && $mergedTables['mappings']['_TBL_MUCASTLE_SGL_'] === 'NativeGuildList', 'Rejected table merging retains distinct base defaults for review.');
$sharedAccounts = ['shared'=>['name'=>'Accounts and VIP share native storage', 'groups'=>[
    '_TBL_MI_'=>draftCreatorGroup('_TBL_MI_', 'Members', ['_CLMN_USERNM_'=>'Username', '_CLMN_MEMBID_'=>'NumericID', '_CLMN_EMAIL_'=>'Email'], 'Me_MuOnline'),
    '_TBL_VIP_'=>draftCreatorGroup('_TBL_VIP_', 'Members', ['_CLMN_VIP_ID_'=>'Username', '_CLMN_VIP_TYPE_'=>'VipLevel', '_CLMN_VIP_DATE_'=>'VipUntil'], 'Me_MuOnline'),
]]];
$sharedAccountResult = $creator->detect($sharedAccounts, ['Me_MuOnline'=>draftCreatorRows('CustomMembers', ['Username','NumericID','Email','VipLevel','VipUntil'])], 'shared');
draftCreatorCheck($sharedAccountResult['complete'], 'Intentional same-default account and VIP storage remains supported after a table rename.');
draftCreatorCheck($sharedAccountResult['mappings']['_TBL_MI_'] === 'CustomMembers' && $sharedAccountResult['mappings']['_TBL_VIP_'] === 'CustomMembers', 'Intentional shared table mappings retain the discovered physical name.');
$splitConnections = ['split'=>['name'=>'Distinct logical databases', 'groups'=>[
    '_TBL_MI_'=>draftCreatorGroup('_TBL_MI_', 'AccountSource', ['_CLMN_USERNM_'=>'Username', '_CLMN_MEMBID_'=>'NumericID', '_CLMN_EMAIL_'=>'Email'], 'Me_MuOnline'),
    '_TBL_CHR_'=>draftCreatorGroup('_TBL_CHR_', 'CharacterSource', $alphaColumns, 'MuOnline'),
]]];
$splitResult = $creator->detect($splitConnections, ['Me_MuOnline'=>draftCreatorRows('SharedPhysical', ['Username','NumericID','Email']), 'MuOnline'=>draftCreatorRows('SharedPhysical', array_values($alphaColumns))], 'split');
draftCreatorCheck($splitResult['complete'], 'Identical physical table names on separate logical connections remain independent.');
draftCreatorCheck($splitResult['mappings']['_TBL_MI_'] === 'SharedPhysical' && $splitResult['mappings']['_TBL_CHR_'] === 'SharedPhysical', 'Distinct connection mappings preserve each independently discovered physical table name.');
$tieCatalogs = $catalogs + ['clone'=>$catalogs['alpha']];
$tieResult = $creator->detect($tieCatalogs, $native);
draftCreatorCheck($tieResult['base'] === '' && !$tieResult['complete'], 'Equivalent automatic base candidates require an explicit choice.');
$explicitTie = $creator->detect($tieCatalogs, $native, 'clone');
draftCreatorCheck($explicitTie['base'] === 'clone' && $explicitTie['complete'], 'An explicit base resolves equivalent catalog candidates.');
$missingConnectionCatalog = ['account'=>['name'=>'Account', 'groups'=>['_TBL_MI_'=>draftCreatorGroup('_TBL_MI_', 'MEMB_INFO', ['_CLMN_USERNM_'=>'memb___id'], 'Me_MuOnline')]]];
$missingConnection = $creator->detect($missingConnectionCatalog, ['MuOnline'=>draftCreatorRows('MEMB_INFO', ['memb___id'])], 'account');
draftCreatorCheck(!$missingConnection['complete'], 'An unavailable logical connection becomes an incomplete discovery.');
draftCreatorCheck($missingConnection['mappings']['_TBL_MI_'] === 'MEMB_INFO', 'Tables found only on the wrong logical connection do not satisfy account mappings.');
draftCreatorCheck(!empty($missingConnection['warnings']) || draftCreatorHasStatus($missingConnection, 'missing'), 'Unavailable metadata has a visible diagnostic.');

foreach([
    ['MuOnline'=>[['table_name'=>'Character']]],
    ['MuOnline'=>'unavailable'],
    ['UnknownConnection'=>$native['MuOnline']],
    ['MuOnline'=>[$native['MuOnline'][0], $native['MuOnline'][0]]],
] as $index=>$badMetadata) draftCreatorReject(static function() use ($creator,$catalogs,$badMetadata): void { $creator->detect($catalogs, $badMetadata, 'alpha'); }, 'Malformed or duplicate catalog metadata is rejected: '.$index.'.');
draftCreatorReject(static function() use ($creator,$catalogs,$native): void { $creator->detect($catalogs, $native, 'unknown'); }, 'An unregistered requested base is rejected.');

$extended = $native;
$extended['MuOnline'] = array_merge($extended['MuOnline'], [
    ['table_name'=>'MSPro Extras', 'column_name'=>'Value'],
    ['table_name'=>'Character', 'column_name'=>'Extra-Option'],
    ['table_name'=>'dbo.Character', 'column_name'=>'Name'],
    ['table_name'=>'Character', 'column_name'=>'Name]; SELECT secret'],
    ['schema_name'=>'archive', 'table_name'=>'Character', 'column_name'=>'Name'],
]);
$extendedResult = $creator->detect($catalogs, $extended, 'alpha');
draftCreatorCheck($extendedResult['complete'] && $extendedResult['mappings'] === $nativeResult['mappings'], 'Unmappable auxiliary objects do not block supported game mappings or alter their spelling.');
draftCreatorCheck(strpos(implode(' ', $extendedResult['warnings']), 'Skipped 5 catalog') !== false, 'Skipped metadata is reported without exposing or using its identifiers.');
$unsupportedRequired = $creator->detect($catalogs, ['MuOnline'=>[['table_name'=>'dbo.Character', 'column_name'=>'Name']]], 'alpha');
draftCreatorCheck(!$unsupportedRequired['complete'], 'Unsupported qualified names cannot satisfy required bare dbo mappings.');
$discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
$universalCatalog = $discovery->fromMetadata($extended);
draftCreatorCheck(count($universalCatalog['flat_metadata']['MuOnline']) === count($native['MuOnline']) && count($universalCatalog['warnings']) === 1, 'Universal inspection applies the same supported catalog filter and reports skipped objects.');
$universalMapping = (new \WebEngine\Backend\Database\Universal\SemanticMapper())->map($universalCatalog);
draftCreatorCheck(strpos(implode(' ', $universalMapping['warnings']), 'Skipped 5 catalog') !== false, 'The backend universal mapping report retains the catalog warning.');

// Real catalogs are trusted source files. Configuration is synthetic and uses an owned temporary directory.
$directory = sys_get_temp_dir().'/webengine-draft-discovery-'.bin2hex(random_bytes(8));
if(!mkdir($directory, 0700)) throw new RuntimeException('Could not create owned fixture directory.');
try {
    $repository = new Repository($directory);
    $initial = ['server_files'=>'xteam', 'website_title'=>'Draft fixture', 'preserved_extension'=>['value'=>17]];
    $repository->save('webengine', $initial);
    $beforeContents = file_get_contents($directory.'/webengine.json');
    $webengine = [];
    require $root.'/includes/config/compatibility.php';
    $modes = new ServerModes($root, $repository, $webengine['file_compatibility']);
    $mspro = $modes->profiles()['mspro'];
    draftCreatorCheck($mspro['base'] === 'xteam' && !$mspro['activated'] && $mspro['pending'], 'MSPRO v17 Season 6 is available as an inactive editable preparation profile.');
    draftCreatorReject(static function() use ($modes): void { $modes->load('mspro'); }, 'Unreviewed MSPRO mappings cannot be loaded by browser, API or callback boot paths.');
    $realCatalogs = [];
    foreach($webengine['file_compatibility'] as $id=>$profile) $realCatalogs[$id] = ['name'=>$profile['name'], 'groups'=>$modes->catalog($id)];
    $msproFacts = json_decode(file_get_contents($root.'/dev/fixtures/mspro-v17-schema.json'), true, 512, JSON_THROW_ON_ERROR);
    $msproRows = $msproFacts['columns'];
    $msproReport = $creator->detect($realCatalogs, ['MuOnline'=>$msproRows, 'Me_MuOnline'=>$msproRows], 'xteam');
    draftCreatorCheck(count($msproFacts['tables']) === 72 && count($msproRows) === 494, 'Retained MSPRO v17 regression catalog contains schema facts only.');
    draftCreatorCheck($msproReport['complete'] && $msproReport['mappings']['_TBL_CHR_'] === 'Character' && $msproReport['mappings']['_CLMN_CHR_RSTS_'] === 'ResetCount', 'MSPRO v17 actual catalog satisfies every required mapping using the compatible base.');
    draftCreatorCheck(strpos(implode(' ', $msproReport['warnings']), 'Skipped 46 catalog') !== false, 'Twenty-three numeric XTR_JewelStore columns per logical connection are reported without aborting discovery.');
    $msproAuto = $creator->detect($realCatalogs, ['MuOnline'=>$msproRows, 'Me_MuOnline'=>$msproRows]);
    draftCreatorCheck($msproAuto['complete'] && $msproAuto['base'] === 'xteam', 'Automatic discovery selects the compatible X-Team behavior for the known MSPRO schema.');
    $modes->saveDraft('mspro', 'MSPRO v17 Season 6', 'xteam', 'Schema-matched MSPRO mappings.', $msproReport['mappings'], $modes->revision());
    draftCreatorCheck($modes->check('mspro', static function(string $connection) use ($msproRows): array { return $msproRows; })['ok'], 'Saved MSPRO mappings pass exact names and storage-family checks against retained metadata.');
    $msproUniversal = $discovery->fromMetadata(['MuOnline'=>$msproRows, 'Me_MuOnline'=>$msproRows]);
    $msproUniversalMapping = (new \WebEngine\Backend\Database\Universal\SemanticMapper())->map($msproUniversal);
    draftCreatorCheck($msproUniversalMapping['ready'] && strpos(implode(' ', $msproUniversalMapping['warnings']), 'Skipped 46 catalog') !== false, 'Universal backend inspection accepts the MSPRO catalog and retains its skip warning.');
    $repository->save('webengine', $initial);
    foreach(['spk-schema.json','spk-live-schema.json'] as $fixture) {
        $facts = json_decode(file_get_contents($root.'/dev/fixtures/'.$fixture), true, 512, JSON_THROW_ON_ERROR);
        $rows = [];
        foreach($facts['columns'] as $column) $rows[] = ['table_name'=>$column['table_name'], 'column_name'=>$column['column_name'], 'data_type'=>$column['data_type'] ?? $column['sql_type'], 'max_length'=>$column['max_length'], 'has_wzmd5'=>false];
        $report = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows], 'spk');
        draftCreatorCheck($report['base'] === 'spk' && $report['complete'], 'Known sanitized SPK catalog is completely discovered: '.$fixture.'.');
        draftCreatorCheck($report['mappings']['_CLMN_CASH_WCOINC_'] === 'WC' && $report['mappings']['_CLMN_ML_ACCID_'] === 'AccountID', 'SPK native coins and master-sidecar ownership stay mapped.');
        $autoReport = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows]);
        draftCreatorCheck($autoReport['base'] === 'spk' && $autoReport['complete'], 'Automatic discovery selects the known SPK layout: '.$fixture.'.');
        $spkMappings = $autoReport['mappings'];
        $spkMetadata = $rows;
        $calls = [];
        $serviceReport = $modes->detectDraft(static function(string $connection) use ($rows,&$calls): array { $calls[] = $connection; return $rows; }, 'spk', $modes->revision());
        draftCreatorCheck($serviceReport['complete'] && count($calls) === 2 && count(array_unique($calls)) === 2, 'Service discovery reads each logical connection once.');
    }
    $facts = json_decode(file_get_contents($root.'/dev/fixtures/mudevs-s21-schema.json'), true, 512, JSON_THROW_ON_ERROR);
    $rows = [];
    foreach($facts['tables'] as $table=>$definition) foreach($definition['columns'] as $column) {
        preg_match('/\(([0-9]+)\)/', (string)$column['size'], $width);
        $rows[] = ['table_name'=>$table, 'column_name'=>$column['name'], 'data_type'=>$column['type'], 'max_length'=>isset($width[1]) ? (int)$width[1] : null];
    }
    $report = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows], 'mudevs-s21');
    draftCreatorCheck($report['complete'] && $report['mappings']['_TBL_ENHANCE_'] === 'EnhanceSkillTree', 'Known MUDevs schema preserves its enhancement-sidecar layout.');
    $autoMudevs = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows]);
    draftCreatorCheck($autoMudevs['base'] === 'mudevs-s21' && $autoMudevs['complete'], 'Automatic discovery selects the known MUDevs layout.');
    $facts = json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'), true, 512, JSON_THROW_ON_ERROR);
    $rows = [];
    foreach($facts['columns'] as $column) $rows[] = ['table_name'=>$column['table_name'], 'column_name'=>$column['column_name'], 'data_type'=>$column['sql_type'], 'max_length'=>$column['max_length']];
    $nativeKayito = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows], 'kayito97k');
    draftCreatorCheck(!$nativeKayito['complete'], 'Native Kayito metadata cannot invent the missing website numeric account identity.');
    $autoNativeKayito = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows]);
    draftCreatorCheck(!$autoNativeKayito['complete'], 'Automatic discovery also keeps unprepared native Kayito incomplete.');
    foreach($facts['columns'] as $column) if($column['table_name'] === 'MEMB_INFO') $rows[] = ['table_name'=>'ZendaWeb_KAYITO_ACCOUNTS', 'column_name'=>$column['column_name'], 'data_type'=>$column['sql_type'], 'max_length'=>$column['max_length']];
    $rows[] = ['table_name'=>'ZendaWeb_KAYITO_ACCOUNTS', 'column_name'=>'memb_guid', 'data_type'=>'int', 'max_length'=>4];
    $preparedKayito = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows], 'kayito97k');
    draftCreatorCheck($preparedKayito['complete'] && $preparedKayito['mappings']['_TBL_MI_'] === 'ZendaWeb_KAYITO_ACCOUNTS', 'Prepared Kayito metadata uses its explicit website account view.');
    $autoPreparedKayito = $creator->detect($realCatalogs, ['MuOnline'=>$rows, 'Me_MuOnline'=>$rows]);
    draftCreatorCheck($autoPreparedKayito['base'] === 'kayito97k' && $autoPreparedKayito['complete'], 'Automatic discovery selects the prepared native Kayito layout.');
    draftCreatorCheck(!isset($preparedKayito['mappings']['_TBL_MASTERLVL_']) && !isset($preparedKayito['mappings']['_CLMN_CHR_STAT_CMD_']), 'Sparse Kayito discovery does not add absent native capabilities.');
    draftCreatorCheck($repository->json('webengine') === $initial && file_get_contents($directory.'/webengine.json') === $beforeContents, 'Detection preserves saved configuration and the active profile byte for byte.');
    $called = false;
    draftCreatorReject(static function() use ($modes,&$called): void { $modes->detectDraft(static function(string $connection) use (&$called): array { $called = true; return []; }, 'spk', 'stale-revision'); }, 'Stale configuration revision blocks service discovery.');
    draftCreatorCheck(!$called, 'Stale discovery is rejected before requesting metadata.');
    try {
        $modes->detectDraft(static function(string $connection): array { throw new RuntimeException('Fixture SQL credential must not reach the owner.'); }, 'spk', $modes->revision());
        throw new RuntimeException('FAIL: metadata exception was not rejected.');
    } catch(DomainException $expected) {
        draftCreatorCheck(strpos($expected->getMessage(), 'credential') === false, 'Service metadata failure exposes a sanitized diagnostic.');
    }
    draftCreatorCheck(file_get_contents($directory.'/webengine.json') === $beforeContents, 'Failed discovery does not change configuration.');
    $draftRevision = $modes->revision();
    $autoDraft = $modes->createAutoDraft('detected-spk', 'Detected SPK', static function(string $connection) use ($spkMetadata): array { return $spkMetadata; }, 'spk', 'Sanitized metadata fixture.', $draftRevision);
    draftCreatorCheck($autoDraft['saved'] && $autoDraft['complete'] && $autoDraft['candidate_id'] === 'detected-spk' && $autoDraft['revision'] === $modes->revision(), 'Backend autodraft detects, saves and returns the current revision.');
    $called = false;
    draftCreatorReject(static function() use ($modes,&$called): void { $modes->createAutoDraft('detected-spk', 'Duplicate', static function(string $connection) use (&$called): array { $called = true; return []; }, 'spk', '', $modes->revision()); }, 'Autodraft cannot overwrite an existing profile.');
    draftCreatorCheck(!$called, 'Duplicate autodraft is rejected before database discovery.');
    $storedDraft = $repository->json('webengine');
    draftCreatorCheck($modes->active() === 'xteam' && $storedDraft['server_modes']['profiles']['detected-spk']['activated'] === false, 'Saving detected mappings creates an inactive draft and preserves the active profile.');
    draftCreatorCheck($modes->catalog('detected-spk') === $modes->catalog('spk'), 'Detected full mapping values round-trip through the normal draft editor catalog.');
    $checkedDraft = $modes->check('detected-spk', static function(string $connection) use ($spkMetadata): array { return $spkMetadata; });
    draftCreatorCheck($checkedDraft['ok'] && $modes->active() === 'xteam', 'A saved detected draft passes metadata checking without activation.');
    draftCreatorCheck($storedDraft['website_title'] === $initial['website_title'] && $storedDraft['preserved_extension'] === $initial['preserved_extension'], 'Saving a detected draft preserves unrelated configuration.');
    draftCreatorReject(static function() use ($modes,$spkMappings,$draftRevision): void { $modes->saveDraft('detected-spk', 'Stale overwrite', 'spk', '', $spkMappings, $draftRevision); }, 'The detected draft save retains revision protection.');
    draftCreatorCheck($repository->json('webengine') === $storedDraft, 'A stale detected draft save cannot overwrite newer configuration.');
    $driftedMetadata = $spkMetadata;
    foreach($driftedMetadata as &$row) if($row['table_name'] === 'Character' && $row['column_name'] === 'Money') $row['data_type'] = 'varchar';
    unset($row);
    $driftedMetadata[] = ['table_name'=>'Character','column_name'=>'ZenBalance','data_type'=>'bigint','max_length'=>8];
    $driftedFetch = static function(string $connection) use ($driftedMetadata): array { return $driftedMetadata; };
    $driftedCheck = $modes->check('detected-spk', $driftedFetch);
    draftCreatorCheck(!$driftedCheck['ok'], 'Saved mapping validation rejects a known numeric storage field that became text.');
    $storageErrors = [];
    foreach($driftedCheck['groups'] as $group) foreach($group['errors'] as $error) $storageErrors[] = $error;
    draftCreatorCheck(strpos(implode(' ', $storageErrors), 'Money') !== false && strpos(implode(' ', $storageErrors), 'numeric') !== false, 'The failed mapping report identifies the exact incompatible field and expected storage family.');
    draftCreatorReject(static function() use ($modes,$driftedFetch): void { $modes->activate('detected-spk', $modes->revision(), $driftedFetch); }, 'Fresh activation rejects changed storage despite an earlier successful check.');
    draftCreatorCheck($repository->json('webengine') === $storedDraft && $modes->active() === 'xteam', 'Rejected storage activation leaves all configuration and the active profile unchanged.');
    $modes->saveDraft('detected-spk', 'Manual balance mapping', 'spk', '', ['_CLMN_CHR_ZEN_'=>'ZenBalance'], $modes->revision());
    draftCreatorCheck($modes->check('detected-spk', $driftedFetch)['ok'], 'An explicitly saved compatible manual column choice is validated by its exact name.');
    draftCreatorCheck($modes->catalog('detected-spk')['_TBL_CHR_']['columns']['_CLMN_CHR_ZEN_']['value'] === 'ZenBalance', 'Validation never remaps an explicit manual choice to another field.');
    $unknownMetadata = $driftedMetadata;
    foreach($unknownMetadata as &$row) if($row['table_name'] === 'Character' && $row['column_name'] === 'ZenBalance') $row['data_type'] = 'CustomBalanceType';
    unset($row);
    draftCreatorCheck($modes->check('detected-spk', static function(string $connection) use ($unknownMetadata): array { return $unknownMetadata; })['ok'], 'An unknown SQL alias type retains presence-only validation rather than inventing its semantics.');
    foreach($unknownMetadata as &$row) if($row['table_name'] === 'Character' && $row['column_name'] === 'ZenBalance') unset($row['data_type']);
    unset($row);
    draftCreatorCheck($modes->check('detected-spk', static function(string $connection) use ($unknownMetadata): array { return $unknownMetadata; })['ok'], 'Missing optional type evidence preserves existing name-only metadata fixtures.');
    $beforeAmbiguous = $repository->json('webengine');
    $emptyFetch = static function(string $connection): array { return []; };
    $ambiguous = $modes->createAutoDraft('ambiguous-fixture', 'Ambiguous', $emptyFetch, '', '', $modes->revision());
    draftCreatorCheck(!$ambiguous['saved'] && $ambiguous['base'] === '' && $repository->json('webengine') === $beforeAmbiguous, 'Ambiguous evidence returns choices without saving or guessing behavior.');
    $incomplete = $modes->createAutoDraft('incomplete-fixture', 'Incomplete', $emptyFetch, 'spk', '', $modes->revision());
    draftCreatorCheck($incomplete['saved'] && !$incomplete['complete'] && !$modes->profiles()['incomplete-fixture']['activated'], 'Explicit-base incomplete evidence can be edited but is never automatically activated.');
    $staleCalled = false;
    draftCreatorReject(static function() use ($modes,&$staleCalled): void { $modes->createAutoDraft('stale-fixture', 'Stale', static function(string $connection) use (&$staleCalled): array { $staleCalled = true; return []; }, 'spk', '', 'stale'); }, 'Stale autodraft revision is rejected.');
    draftCreatorCheck(!$staleCalled && $modes->active() === 'xteam', 'Stale autodraft neither reads metadata nor changes the active mapping.');
} finally {
    // Only known configuration/profile files inside this owned fixture directory.
    foreach(['webengine.json','webengine.json.lock','server-mode-profiles.json','server-mode-profiles.json.lock'] as $file) if(is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
    if(!rmdir($directory)) throw new RuntimeException('Owned fixture directory was not empty after cleanup.');
}
echo 'PASS: '.$checks.' custom Server Mode draft discovery checks. Synthetic and sanitized catalog metadata only.'.PHP_EOL;

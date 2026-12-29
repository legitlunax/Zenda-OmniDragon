<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/** Isolated upstream Season 21 content checks. No live configuration or database changes. */
$root = dirname(__DIR__, 2);
if (($argv[1] ?? '') === '--worker') {
    $file = $argv[2] ?? '';
    if (!in_array($file, ['igcn-s21.tables.php', 'igcn.tables.php', 'xteam.tables.php'], true)) exit(2);
    if (($argv[3] ?? '') === 'override') {
        define('_TBL_CHR_', 'S21FixtureCharacter');
        define('_CLMN_CHR_NAME_', 'FixtureName');
    }
    $custom = [];
    require $root.'/includes/config/'.$file;
    require $root.'/includes/config/'.$file;
    echo json_encode(['custom'=>$custom, 'table'=>_TBL_CHR_, 'column'=>_CLMN_CHR_NAME_,
        'master_table'=>_TBL_MASTERLVL_, 'master_level'=>_CLMN_ML_LVL_,
        'gens_table'=>_TBL_GENS_, 'vip_table'=>_TBL_VIP_], JSON_THROW_ON_ERROR);
    exit;
}
$checks = 0;
function s21Check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;
}
function s21Content(string $file, bool $override = false): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $file, $override ? 'override' : ''],
        [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated mapping test.');
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    s21Check($exit === 0 && $error === '', 'Mapping loads twice without warnings: '.$file.' '.$error);
    return json_decode($output, true, 64, JSON_THROW_ON_ERROR);
}
$data = s21Content('igcn-s21.tables.php');
$custom = $data['custom']; $classes = $custom['character_class'];
s21Check(count($classes) === 76, 'Complete upstream catalog contains 76 class evolutions.');
$families = [
    0=>[18,18,15,30,0], 16=>[28,20,25,10,0], 32=>[22,25,15,20,0],
    48=>[26,26,26,16,0], 64=>[26,20,20,15,25], 80=>[21,21,18,23,0],
    96=>[32,27,25,20,0], 112=>[30,30,25,24,0], 128=>[13,18,14,40,0],
    144=>[28,30,15,10,0], 160=>[28,30,15,10,0], 176=>[19,19,15,30,0],
    192=>[18,18,19,30,0], 208=>[25,28,15,10,0], 224=>[15,20,23,15,0],
    240=>[26,18,19,20,0],
];
foreach ($families as $family=>$stats) {
    $offsets = in_array($family, [48,64,96,112], true) ? [0,2,6,14] : [0,1,3,7,15];
    foreach ($offsets as $offset) {
        $id = $family + $offset;
        s21Check(isset($classes[$id]), 'Class advancement is registered: '.$id);
        $entry = $classes[$id];
        s21Check($entry['class_group'] === $family && ($id & 240) === $family, 'Correct class family: '.$id);
        s21Check(array_values($entry['base_stats']) === $stats, 'Upstream base stats apply to each evolution: '.$id);
        s21Check(is_file($root.'/templates/default/img/character-avatars/'.$entry[2]), 'Class portrait exists: '.$id);
    }
    s21Check(isset($custom['rankings_classgroup_filter'][$family]), 'Ranking filter exists for family: '.$family);
}
s21Check($classes[239][0] === 'Creator' && $classes[255][0] === 'Templar Commander', 'Latest class evolution names match upstream.');
s21Check($classes[135][1] === 'MRW' && $classes[209][1] === 'MIK', 'Upstream class abbreviations are unambiguous.');
s21Check($custom['character_cmd'] === [64,66,70,78], 'Command is available for all Dark Lord advancements.');
foreach ([140=>'Bloody Tarkan',141=>'Tormenta Island',142=>'Twisted Karutan',143=>'Kardamahal Underground Temple',144=>'Swamp of Destruction',145=>'Aquilas Temple'] as $id=>$name)
    s21Check(($custom['map_list'][$id] ?? null) === $name, 'New map has the upstream name: '.$id);
s21Check($data['master_table'] === 'Character' && $data['master_level'] === 'mLevel', 'IGCN master data stays in the Character mapping.');
s21Check($data['gens_table'] === 'IGC_Gens' && $data['vip_table'] === 'T_VIPList', 'IGCN Gens and VIP mappings remain explicit.');
$override = s21Content('igcn-s21.tables.php', true);
s21Check($override['table'] === 'S21FixtureCharacter' && $override['column'] === 'FixtureName', 'Guarded mapping honors committed AdminCP overrides.');
s21Check($override['custom'] === $custom, 'Identifier overrides preserve class and map data.');
foreach (['igcn.tables.php','xteam.tables.php'] as $legacy) {
    $old = s21Content($legacy);
    s21Check(!isset($old['custom']['character_class'][239]) && !isset($old['custom']['character_class'][255]), 'Existing adapter catalog remains unchanged: '.$legacy);
}
foreach (['en','es','pt'] as $language) {
    $lang = [];
    require $root.'/includes/languages/'.$language.'/language.php';
    foreach ([16,17] as $filter) s21Check(is_string($lang['rankings_filter_'.$filter] ?? null) && $lang['rankings_filter_'.$filter] !== '', 'New ranking filter is translated: '.$language.' '.$filter);
}
foreach (['alc','cru'] as $portrait) {
    foreach (['character-avatars','profiles'] as $directory) {
        $path = $root.'/templates/default/img/'.$directory.'/'.$portrait.'.jpg';
        $image = getimagesize($path);
        s21Check(is_array($image) && $image[0] > 0 && $image[1] > 0 && $image[2] === IMAGETYPE_JPEG, 'Valid copied JPEG artwork: '.$directory.'/'.$portrait);
    }
}
$css = file_get_contents($root.'/templates/default/css/player-profile.css');
s21Check(strpos($css, '[data-character-family="224"]') !== false && strpos($css, "../img/profiles/alc.jpg") !== false, 'Alchemist family receives profile artwork.');
s21Check(strpos($css, '[data-character-family="240"]') !== false && strpos($css, "../img/profiles/cru.jpg") !== false, 'Crusader family receives profile artwork.');
echo 'PASS: '.$checks.' Season 21 content checks.'.PHP_EOL;

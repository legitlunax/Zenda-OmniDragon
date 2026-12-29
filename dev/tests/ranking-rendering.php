<?php
/** Constructor-free standard ranking views; synthetic connections, cache and helpers only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$capture = ($argv[1] ?? '') === '--capture';
if (count($argv) > ($capture ? 2 : 1)) { fwrite(STDERR, 'Unsupported ranking fixture option.'.PHP_EOL); exit(2); }
require dirname(__DIR__, 2).'/includes/classes/class.newrankings.php';
define('__BASE_URL__', 'https://fixture.invalid/');
$temporaryRoot = sys_get_temp_dir().'/webengine-ranking-render-'.bin2hex(random_bytes(8));
mkdir($temporaryRoot, 0700); define('__PATH_CACHE__', $temporaryRoot.'/');
date_default_timezone_set('UTC');
$checks = 0; $helperCalls = []; $renderingOnly = false;
function rankingRenderCheck(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; }
function rankingReadGuard(): void { if ($GLOBALS['renderingOnly']) throw new RuntimeException('Renderer attempted a read.'); }
function rankingHelper(string $key): void { global $helperCalls; $helperCalls[$key] = ($helperCalls[$key] ?? 0) + 1; }
function check_value($value) { return $value !== null && $value !== '' && $value !== false; }
function config($key, $return = false) { rankingReadGuard(); rankingHelper('config.'.$key); return ['player_profiles'=>true, 'guild_profiles'=>true, 'character_avatars_dir'=>'avatars', 'error_reporting'=>false][$key] ?? null; }
function loadConfig($name) { rankingReadGuard(); rankingHelper('loadConfig.'.$name); return ['max_members'=>2]; }
function loadCache($name) { rankingReadGuard(); rankingHelper('loadCache.'.$name); return ['Alpha', 'Beta', 'Delta']; }
function message($level, $text) { echo '<p class="fixture-'.$level.'">'.htmlspecialchars($text).'</p>'; }
function getPlayerClass($class = 0) { return [0=>'Wizard',16=>'Knight',32=>'Elf'][$class] ?? 'Unknown'; }
function getPlayerClassAvatar($class = 0, $html = true, $tooltip = true, $css = null) {
    $directory = config('character_avatars_dir', true);
    return '<img class="'.($css ?? '').'" data-class="'.$class.'" src="'.$directory.'/'.$class.'.png" />';
}
function playerProfile($name) { return config('player_profiles', true) ? '<a href="'.__BASE_URL__.'player/'.urlencode($name).'/">'.$name.'</a>' : $name; }
function guildProfile($name) { return config('guild_profiles', true) ? '<a href="'.__BASE_URL__.'guild/'.urlencode($name).'/">'.$name.'</a>' : $name; }
function returnGuildLogo($mark = '', $size = 40) { return '<img data-mark="'.$mark.'" width="'.$size.'" />'; }
function returnMapName($value = 0) { if ($value === 999) config('error_reporting', true); return $value === 999 ? 'Lorencia Bar' : 'Map '.$value; }
function returnPkLevel($value) { return 'PK '.$value; }
function renderRankingsRowClass($position) { return 'ranking-custom-row'.($position <= 3 ? ' mu-row-top'.$position : ''); }
class Connection { public static function Database($name) { throw new RuntimeException('The fixture must never run the database constructor.'); } }
final class RankingRenderDatabase {
    public array $queries = [], $definitions, $rows, $guilds;
    public function __construct(array $definitions, array $rows, array $guilds) { $this->definitions=$definitions; $this->rows=$rows; $this->guilds=$guilds; }
    public function query($sql, $params = []) { throw new RuntimeException('No DDL or mutation is allowed in this fixture.'); }
    public function query_fetch($sql, $params = []) {
        rankingReadGuard(); $this->queries[] = [$sql, $params];
        if (strpos($sql, 'FROM ZendaWeb_NEWRANKINGS') !== false) {
            if (strpos($sql, 'WHERE slug=') !== false) return array_values(array_filter($this->definitions, static function ($def) use ($params) { return $def['slug'] === $params[0]; }));
            return $this->definitions;
        }
        if (strpos($sql, 'SELECT TOP 200') === 0) return $this->guilds;
        if (strpos($sql, 'WHERE LOWER(') !== false) return [['Name'=>'Alpha','G_Name'=>'AlphaGuild'],['Name'=>'Beta','G_Name'=>'AlphaGuild'],['Name'=>'Delta','G_Name'=>'DeltaGuild']];
        if (strpos($sql, 'SELECT C.') === 0) return [['Name'=>'Alpha','Class'=>16,'G_Name'=>'AlphaGuild','G_Mark'=>'AA'],['Name'=>'Beta','Class'=>32,'G_Name'=>'','G_Mark'=>'']];
        foreach ($this->definitions as $def) if (strpos($sql, 'FROM '.$def['query_from']) !== false) return $this->rows[$def['slug']] ?? [];
        throw new RuntimeException('Unexpected synthetic ranking read.');
    }
}
$columns = [
    ['col'=>'Name','label'=>'Player <name>','type'=>'character_name'], ['col'=>'Class','label'=>'Class','type'=>'character_class'],
    ['col'=>'Number','label'=>'Score','type'=>'number','format'=>'2,.,,'], ['col'=>'Other','label'=>'Plain number','type'=>'number'],
    ['col'=>'Map','label'=>'Map','type'=>'map_name'], ['col'=>'Pk','label'=>'PK','type'=>'pk_level'],
    ['col'=>'Avatar','label'=>'Avatar','type'=>'avatar_class'], ['col'=>'Guild','label'=>'Guild','type'=>'guild_name'],
    ['col'=>'Logo','label'=>'Logo','type'=>'guild_logo'], ['col'=>'Text','label'=>'Text','type'=>'text']
];
$base = ['query_type'=>'table','query_join'=>'','query_where'=>'','query_orderby'=>'Number DESC','results_limit'=>4,'cache_ttl'=>60,'display_template'=>'simple_list','columns_definition'=>json_encode($columns)];
$definitions = [
    $base+['id'=>1,'slug'=>'levels','title'=>'Levels <strong>','query_select'=>'*','query_from'=>'SyntheticLevels'],
    $base+['id'=>2,'slug'=>'empty','title'=>'Empty','query_select'=>'*','query_from'=>'SyntheticEmpty'],
    array_replace($base, ['id'=>3,'slug'=>'guilds','title'=>'Guilds','query_select'=>'G_Name,G_Score','query_from'=>'SyntheticGuilds','display_template'=>'guild_list']),
    array_replace($base, ['id'=>4,'slug'=>'invalid-columns','title'=>'Invalid columns','query_select'=>'*','query_from'=>'SyntheticInvalid','columns_definition'=>'{broken'])
];
$players = [
    ['Name'=>'Alpha','Number'=>1234.5,'Other'=>50,'Map'=>999,'Pk'=>3,'Avatar'=>0,'Guild'=>'AlphaGuild','G_Mark'=>'AA','G_Master'=>'Master <A>','Logo'=>'AA','Text'=>'<script>fixture</script>'],
    ['Name'=>'Beta','Class'=>0,'Number'=>7,'Other'=>0,'Map'=>0,'Pk'=>1,'Avatar'=>16,'Guild'=>'','Logo'=>'','Text'=>'<&>'],
    ['Name'=>'Gamma','Class'=>16,'Number'=>2,'Other'=>null,'Map'=>'','Pk'=>0,'Avatar'=>32,'Guild'=>'OtherGuild','Logo'=>'CC','Text'=>'text']
];
$guilds = [
    ['G_Name'=>'AlphaGuild','G_Mark'=>'AA','G_Master'=>'MasterA','G_Score'=>10,'Admission'=>'open','Members'=>1],
    ['G_Name'=>'FullGuild','G_Mark'=>'BB','G_Master'=>'MasterB','G_Score'=>9,'Admission'=>'open','Members'=>2],
    ['G_Name'=>'InviteGuild','G_Mark'=>'CC','G_Master'=>'MasterC','G_Score'=>8,'Admission'=>'invite','Members'=>0],
    ['G_Name'=>'DeltaGuild','G_Mark'=>'DD','G_Master'=>'MasterD','G_Score'=>7,'Admission'=>'open','Members'=>0]
];
$snapshots = ['levels'=>$players, 'empty'=>[], 'invalid-columns'=>$players, 'guilds'=>[['G_Name'=>'FullGuild','G_Score'=>99],['G_Name'=>'ALPHAGUILD','G_Score'=>50],['G_Name'=>'AbsentGuild','G_Score'=>20]]];
// Neutral-brand rendering baseline; all 42 SQL fingerprints verified unchanged.
$expected = array (
  'en.menu' => 
  array (
    0 => '7ab66b0a75c2e445fc35adca57b924b78d24190b4c22312ff7326c2bc65d19bf',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.menu-guild' => 
  array (
    0 => '9c80d58875aa38bc73042bc748077a746b301aeb2f087df2f91c970dfc1cf6cc',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.menu-fame' => 
  array (
    0 => '9eb18eaf43ac789158581f6b90a6fca025c127d477cebf2e8110e36937ee57ff',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.menu-honor' => 
  array (
    0 => 'd3d2a28e40226b1a9627e2b5e32a59743c471eeaf0c3108016bfb3cb6f388d2e',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.menu-empty' => 
  array (
    0 => '507321a044010eb7208db831794784c73a409ef75305930ed47e5af56fbe5fdc',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.list' => 
  array (
    0 => '1b6995970d7ea28a16974ffd075b004f4d4f48154e27146600551d6901168869',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.list-empty' => 
  array (
    0 => '0613c8bbb92d2db0b972f4f608605b118987ef139a2b3de9b4ce8f8dad5ba0a0',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'en.players' => 
  array (
    0 => 'e437e766bea6f9cbf1ce37ac5070e1b4ffa77c060109315950052a45199a1315',
    1 => '0f72663e402ad1a69ee0f078b5a31d474c1cf2f205f6d06477f9fa62374731d5',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'en.empty' => 
  array (
    0 => '483db73175ce7e91cc5dac44fd1c85dbc6e5a8adebe6b0a4bcb3e59861c8738e',
    1 => '0213aaf09d3ac42cfc732e41ae29a808d116658b4a3031d89dd72526256dee67',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'en.missing' => 
  array (
    0 => 'a46aa792c24a75a856a6360610e8aeccda429da1896f2a26a68573135696dc54',
    1 => '29eb2b506ab80f81ed7a9943ea955b252e98e3620d0c947a2d7ded28e4000efe',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'en.invalid-columns' => 
  array (
    0 => 'a731bc5d70c81d6cdd93d8452bb90c3724164059a7da07ea2949c544fb62f7a8',
    1 => '6d031cd7f0a53aecb48e0492e2f066fd00f5aab2c3d16d8649841d059a2f4a2f',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'en.guild-center' => 
  array (
    0 => '595eb347060e117aa5738d03af7e6ebdf36121c99f5091c5ce4d6502333bd1f7',
    1 => '80fd149c4e3c56bea7eea53980563917dd0d32830c9c481cb0823b739549b343',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.guild-empty' => 
  array (
    0 => '6fb65000691eeee30744821395b9bf752958539d5bebc63e1a5f0df4db396a6c',
    1 => '6728bc0e717f42d0b6be7dcea4f22a7117e71409db0b6d3d5d233f4a317c4963',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'en.page' => 
  array (
    0 => '93fd7ec86400f7f3e8de5dbf646df70cc3d15ea3a27f047971b88c47f9efdd8a',
    1 => 'adb263e29078035695943e4fdf4f938c54df1405dcffa07adec784b6bf3cc58d',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 4,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.menu' => 
  array (
    0 => '067bbc230a0efeb65a89a0fc16cf704fe2a24b617b3f72a3c47dc329a9107cf0',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.menu-guild' => 
  array (
    0 => '18ad47f72904b71e06005e4bff864d1db9031d1625712a4ab4ef512db6e3be59',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.menu-fame' => 
  array (
    0 => 'c963d883509452441c0f481b5a29ed344c9d3126cb9594f4c5b6e8b0b65cd549',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.menu-honor' => 
  array (
    0 => '191d385a484a7b4a659d30f244f19a23006d35c50f80c93608e79290ac32cd23',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.menu-empty' => 
  array (
    0 => 'f5a69ea62655b3cb124158de283f521e287b0ede168eb4a053998bf02c315639',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.list' => 
  array (
    0 => 'bd165156f4c97a2b1d49820cb5b723481fa21214d2478b22908ef6626d13e69c',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.list-empty' => 
  array (
    0 => 'f448f3a0b3ca324faea2ad7442295baebe98cc4209d0123eb99fc77e7d703909',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'es.players' => 
  array (
    0 => 'de92bca08e8d098cca63267e1f368bc3960aa7666ac08a5e45b62b297c9a8790',
    1 => '0f72663e402ad1a69ee0f078b5a31d474c1cf2f205f6d06477f9fa62374731d5',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'es.empty' => 
  array (
    0 => 'ec5deed00ef71343409e0c93277d4232257114107c16c1524384951867c001c1',
    1 => '0213aaf09d3ac42cfc732e41ae29a808d116658b4a3031d89dd72526256dee67',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'es.missing' => 
  array (
    0 => 'a46aa792c24a75a856a6360610e8aeccda429da1896f2a26a68573135696dc54',
    1 => '29eb2b506ab80f81ed7a9943ea955b252e98e3620d0c947a2d7ded28e4000efe',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'es.invalid-columns' => 
  array (
    0 => '42710c020f6f57e3bebe99ffe91f9ba74b5fb7883dfdc28f8c21ec9bcaba6c21',
    1 => '6d031cd7f0a53aecb48e0492e2f066fd00f5aab2c3d16d8649841d059a2f4a2f',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'es.guild-center' => 
  array (
    0 => '301400549eb7f872be5d904213c754ad815be09676c9fd58eaa6ba738973acde',
    1 => '80fd149c4e3c56bea7eea53980563917dd0d32830c9c481cb0823b739549b343',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.guild-empty' => 
  array (
    0 => '855817067752f732dc40d06c4154efeb2e4f339a6ce5776bebcdc2bf31aa7e8c',
    1 => '6728bc0e717f42d0b6be7dcea4f22a7117e71409db0b6d3d5d233f4a317c4963',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'es.page' => 
  array (
    0 => '843976eb653dfb51aae4f3bd7a6b9c80cdb02dcbd8344be335687880a0442c16',
    1 => 'adb263e29078035695943e4fdf4f938c54df1405dcffa07adec784b6bf3cc58d',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 4,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.menu' => 
  array (
    0 => 'caba5184ee9b005ea8ff6dc7b005f5527770b2babf872264862b91d6599d7be5',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.menu-guild' => 
  array (
    0 => 'c04d30b92107048ca82298c23ec9cca6454f0a71dc585f9a56733012ec3c855a',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.menu-fame' => 
  array (
    0 => '074a3e0699942c430759bf1bbbdde4d3ea029b9cb78b73e3572037318aac1193',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.menu-honor' => 
  array (
    0 => 'd1cab4703e992c171a57e06dbdd0d734f44602fbe28d04433904cf704ae75c4d',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.menu-empty' => 
  array (
    0 => '64572fe0dcce952f52672ad798dcf39834ca585fc19b56e5b05f69ad92283d92',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.list' => 
  array (
    0 => '3491ef6159ded9b2d0c46fe2a1c31f4d3414c102f4ae45fbc1aa107d44a71c16',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.list-empty' => 
  array (
    0 => 'e31ee208f1e83808f51547461533fd183cf11a3ec7bd8a376854a1a563785da5',
    1 => '2ec181b3da3cc00fdedb9f67f06900fb8e6187bbd9a6962b1bf5d6b992afca11',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'pt.players' => 
  array (
    0 => 'b6ef3981c36dca32011ae9682488b3a30a4e51304c259c94d9f1083c9b9b738f',
    1 => '0f72663e402ad1a69ee0f078b5a31d474c1cf2f205f6d06477f9fa62374731d5',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'pt.empty' => 
  array (
    0 => '0345c03df85dc5d1b3a3bf4067b8baaa6c3effaa29b8baa37e88e6464cfaa85d',
    1 => '0213aaf09d3ac42cfc732e41ae29a808d116658b4a3031d89dd72526256dee67',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'pt.missing' => 
  array (
    0 => 'a46aa792c24a75a856a6360610e8aeccda429da1896f2a26a68573135696dc54',
    1 => '29eb2b506ab80f81ed7a9943ea955b252e98e3620d0c947a2d7ded28e4000efe',
    2 => 
    array (
      'config.server_name' => 2,
    ),
  ),
  'pt.invalid-columns' => 
  array (
    0 => '79086e888903282ad56461472ca49d275fe10ed32a813ad80acc9092bc2e5c92',
    1 => '6d031cd7f0a53aecb48e0492e2f066fd00f5aab2c3d16d8649841d059a2f4a2f',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
    ),
  ),
  'pt.guild-center' => 
  array (
    0 => 'df78673d9de60f207119279e8286779e86cb992257210f505cfe4cc7ca7e0ed6',
    1 => '80fd149c4e3c56bea7eea53980563917dd0d32830c9c481cb0823b739549b343',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.guild-empty' => 
  array (
    0 => 'c1dfac9e51c257200b0d6348956b55bfe635229ad29d3524c7245ab854d18995',
    1 => '6728bc0e717f42d0b6be7dcea4f22a7117e71409db0b6d3d5d233f4a317c4963',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.server_files' => 1,
      'config.server_name' => 2,
      'loadCache.online_characters.cache' => 1,
      'loadConfig.guilds' => 2,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
  'pt.page' => 
  array (
    0 => 'b50ff8b25f194a69c7a15978afa277914aa86f150ed846b482312445c05bca1e',
    1 => 'adb263e29078035695943e4fdf4f938c54df1405dcffa07adec784b6bf3cc58d',
    2 => 
    array (
      'config.SQL_DB_2_NAME' => 1,
      'config.SQL_DB_HOST' => 1,
      'config.SQL_DB_NAME' => 1,
      'config.SQL_DB_PORT' => 1,
      'config.SQL_USE_2_DB' => 1,
      'config.character_avatars_dir' => 6,
      'config.error_reporting' => 1,
      'config.guild_profiles' => 3,
      'config.player_profiles' => 3,
      'config.server_files' => 1,
      'config.server_name' => 4,
      'loadConfig.guilds' => 1,
      'loadConfig.halloffame' => 1,
      'loadConfig.hallofhonor' => 1,
    ),
  ),
);
$actual = [];
try {
    foreach (['en','es','pt'] as $language) foreach (['menu','menu-guild','menu-fame','menu-honor','menu-empty','list','list-empty','players','empty','missing','invalid-columns','guild-center','guild-empty','page'] as $scenario) {
        $_SESSION = ['language_display'=>$language]; $helperCalls = [];
        $defs = in_array($scenario, ['menu-empty','list-empty'], true) ? [] : $definitions;
        $db = new RankingRenderDatabase($defs, $snapshots, $scenario === 'guild-empty' ? [] : $guilds);
        $reflection = new ReflectionClass(NewRankings::class); $service = $reflection->newInstanceWithoutConstructor();
        foreach (['_mu','_me'] as $name) { $property=$reflection->getProperty($name); $property->setAccessible(true); $property->setValue($service,$db); }
        foreach ($defs as $def) {
            rankingRenderCheck($service->updateCache($def['slug'], $snapshots[$def['slug']] ?? [], $def), 'Synthetic snapshot is written only inside the owned cache directory.');
            touch($temporaryRoot.'/newrankings_'.$def['slug'].'.cache', 1609459200); clearstatcache();
        }
        $db->queries=[]; $helperCalls=[];
        ob_start();
        try {
            switch ($scenario) {
                case 'menu': case 'menu-empty': $service->renderMenu(); break;
                case 'menu-guild': $service->renderMenu('guilds'); break;
                case 'menu-fame': $service->renderMenu('hall-of-fame'); break;
                case 'menu-honor': $service->renderMenu('hall-of-honor'); break;
                case 'list': case 'list-empty': $service->renderList(); break;
                case 'players': $service->renderRanking('levels'); break;
                case 'empty': $service->renderRanking('empty'); break;
                case 'missing': $service->renderRanking('missing'); break;
                case 'invalid-columns': $service->renderRanking('invalid-columns'); break;
                case 'guild-center': $service->renderRanking('guilds'); break;
                case 'guild-empty': $service->renderGuildCenter($definitions[2]); break;
                case 'page': echo '<section class="nr-page">'; $service->renderMenu('levels'); $service->renderRanking('levels'); echo '</section>'; break;
            }
        } finally { $html = ob_get_clean(); }
        ksort($helperCalls);
        $key=$language.'.'.$scenario;
        $actual[$key]=[hash('sha256',$html), hash('sha256',json_encode($db->queries)), $helperCalls];
        if (!$capture) rankingRenderCheck(isset($expected[$key]) && $actual[$key] === $expected[$key], 'Prepared rendering preserves exact '.$key.' HTML, read contracts and conditional helper counts.');
    }
    if (!$capture) {
        // Independently supply the renderer contract, then deny every fixture read while it renders.
        $_SESSION = ['language_display'=>'en'];
        $db = new RankingRenderDatabase($definitions, $snapshots, $guilds);
        $reflection = new ReflectionClass(NewRankings::class); $service = $reflection->newInstanceWithoutConstructor();
        foreach (['_mu','_me'] as $name) { $property=$reflection->getProperty($name); $property->setAccessible(true); $property->setValue($service,$db); }
        $invoke = static function (string $method, array $arguments = []) use ($reflection, $service) {
            $method = $reflection->getMethod($method); $method->setAccessible(true); return $method->invokeArgs($service,$arguments);
        };
        $copy = [];
        foreach (['eyebrow','subtitle','empty','updated','players','guilds','hall','rankings','explore','open'] as $key) $copy[$key] = $invoke('_text',[$key]);
        $rows = $invoke('_enrichCharacters',[$players]);
        $rankingView = ['definition'=>['title'=>$definitions[0]['title']], 'rows'=>$rows, 'columns'=>$columns, 'guild'=>false,
            'updated_at'=>1609459200, 'cells'=>$invoke('_rankingCells',[$rows,$columns,false])];
        $publicDefinitions = [];
        foreach ($definitions as $def) $publicDefinitions[] = ['title'=>$def['title'],'slug'=>$def['slug'],'guild'=>$invoke('_isGuildRanking',[$def])];
        $directory = $invoke('_guildDirectoryData'); $ranked = []; $byName = [];
        foreach ($directory as $guild) $byName[strtolower($guild['G_Name'])]=$guild;
        foreach ($snapshots['guilds'] as $row) if (isset($byName[strtolower($row['G_Name'])])) $ranked[]=array_replace($byName[strtolower($row['G_Name'])],$row);
        $recruiting=[]; $full=0; $active=$directory;
        foreach ($directory as $guild) { if ((int)$guild['Members']>=2) ++$full; if ($guild['Admission']!=='invite'&&(int)$guild['Members']<2) $recruiting[]=$guild; }
        usort($active, static function ($a,$b) { return (int)$b['Online']-(int)$a['Online']; });
        $guildView=['guilds'=>$directory,'ranked'=>$ranked,'guild_copy'=>$invoke('_guildCopy'),'capacity'=>2,'recruiting'=>$recruiting,'full'=>$full,'active'=>$active];
        $readCount=count($db->queries); $beforeHelpers=$helperCalls;
        $renderer=new WebEngine\Backend\Rankings\Renderer($copy,__BASE_URL__);
        $renderingOnly=true;
        try {
            foreach ([['ranking',$rankingView,'players'], ['menu',['definitions'=>$publicDefinitions,'guild_slug'=>'guilds','current_slug'=>''],'menu'],
                ['listing',['definitions'=>$publicDefinitions],'list'], ['guildCenter',$guildView,'guild-center']] as [$method,$view,$baseline]) {
                ob_start(); try { $renderer->$method($view); } finally { $html=ob_get_clean(); }
                rankingRenderCheck(hash('sha256',$html)===$expected['en.'.$baseline][0], 'Independent prepared '.$method.' rendering matches the original HTML without dependencies.');
            }
        } finally { $renderingOnly=false; }
        rankingRenderCheck(count($db->queries)===$readCount&&$helperCalls===$beforeHelpers, 'Prepared render methods issue no configuration, cache or database reads.');
    }
    if ($capture) echo var_export($actual, true).PHP_EOL;
    else echo 'PASS: '.$checks.' isolated standard ranking rendering checks. Constructor DDL, installed connections and HTTP were not used.'.PHP_EOL;
} finally {
    foreach (glob($temporaryRoot.'/*') as $file) unlink($file);
    rmdir($temporaryRoot);
}

<?php
// Read-only schema/task-definition inspection. No application boot or player rows.
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root.'/includes/classes/class.database.php';
$config = json_decode(file_get_contents($root.'/includes/config/webengine.json'), true, 64, JSON_THROW_ON_ERROR);
$database = new dB($config['SQL_DB_HOST'], $config['SQL_DB_PORT'], $config['SQL_DB_NAME'], $config['SQL_DB_USER'], $config['SQL_DB_PASS'], $config['SQL_PDO_DRIVER']);
if($database->dead) { echo "Schema inspection connection unavailable.\n"; exit(1); }
foreach(['Top_3_BC', 'Top_3_CC', 'Top_3_DS', 'ZendaWeb_GUILD_SETTINGS', 'ZendaWeb_GUILD_AUDIT', 'Guild', 'GuildMember', 'Hunt_Ranking', 'Hunt_Ranking_Week'] as $table) {
    $statement = $database->db->query("SELECT OBJECT_ID('dbo.".$table."') AS object_id");
    if($statement === false) { echo "Schema metadata query unavailable.\n"; exit(1); }
    $row = $statement->fetch(PDO::FETCH_ASSOC); $statement->closeCursor();
    echo json_encode(['object' => $table, 'exists' => !empty($row['object_id'])]).PHP_EOL;
}
// Task filenames and IDs are deployment metadata; account/order data is excluded.
$statement = $database->db->query('SELECT cron_id, cron_file_run, cron_status FROM dbo.ZendaWeb_CRON ORDER BY cron_id');
if($statement === false) { echo "Task definitions unavailable.\n"; exit(1); }
while($row = $statement->fetch(PDO::FETCH_ASSOC)) {
    if(!preg_match('/\A[A-Za-z0-9_-]+\.php\z/D', $row['cron_file_run'])) continue;
    echo json_encode(['task_id' => (int)$row['cron_id'], 'file' => $row['cron_file_run'], 'enabled' => (bool)$row['cron_status']]).PHP_EOL;
}
$statement->closeCursor();
$statement=$database->db->query("SELECT t.name AS table_name,c.name AS column_name,ty.name AS data_type,c.max_length FROM sys.tables t JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE (t.name='Guild' AND c.name='G_Name') OR (t.name='ZendaWeb_ACCOUNT_COUNTRY' AND c.name IN ('account','country'))");
if($statement!==false){while($row=$statement->fetch(PDO::FETCH_ASSOC))echo json_encode(['schema'=>$row]).PHP_EOL;$statement->closeCursor();}
require_once $root.'/includes/backend/autoload.php';
\WebEngine\Backend\Kernel::instance($root)->serverModes()->load(strtolower($config['server_files']));
require_once $root.'/includes/config/webengine.tables.php';
$accountDatabase = new dB($config['SQL_DB_HOST'], $config['SQL_DB_PORT'], !empty($config['SQL_USE_2_DB']) ? $config['SQL_DB_2_NAME'] : $config['SQL_DB_NAME'], $config['SQL_DB_USER'], $config['SQL_DB_PASS'], $config['SQL_PDO_DRIVER']);
$queries = [
    'account_country' => [$accountDatabase, 'SELECT TOP 0 '._CLMN_MS_MEMBID_.', '._CLMN_MS_IP_.' FROM '._TBL_MS_.' WHERE '._CLMN_MS_MEMBID_.' NOT IN(SELECT account FROM '.ZendaWeb_ACCOUNT_COUNTRY.') AND '._CLMN_MS_IP_.' IS NOT NULL'],
    'guild_profile' => [$database, "SELECT TOP 0 COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM GuildMember gm WHERE gm.G_Name=g.G_Name) AS Members FROM Guild g LEFT JOIN ZendaWeb_GUILD_SETTINGS s ON s.GuildId=g.Number AND s.GuildName=g.G_Name AND s.MasterName=g.G_Master WHERE g.G_Name=N''"],
];
foreach($queries as $label => $query) {
    $statement = $query[0]->db->query($query[1]);
    $info = $statement === false ? $query[0]->db->errorInfo() : [];
    $kind = 'none';
    foreach(['collation', 'Invalid column', 'Invalid object', 'permission', 'conversion'] as $candidate) if(stripos($info[2] ?? '', $candidate) !== false) $kind = $candidate;
    echo json_encode(['compile_only' => $label, 'ok' => $statement !== false, 'sqlstate' => $info[0] ?? null, 'native_code' => $info[1] ?? null, 'category' => $kind]).PHP_EOL;
    if($statement !== false) $statement->closeCursor();
}
$probes = [
    'account_country_prepared' => [$accountDatabase, 'SELECT TOP 0 '._CLMN_MS_MEMBID_.', '._CLMN_MS_IP_.' FROM '._TBL_MS_.' WHERE '._CLMN_MS_MEMBID_.' NOT IN(SELECT account FROM '.ZendaWeb_ACCOUNT_COUNTRY.') AND '._CLMN_MS_IP_.' IS NOT NULL', []],
    'guild_profile_prepared' => [$database, "SELECT TOP 0 COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM GuildMember gm WHERE gm.G_Name=g.G_Name) AS Members FROM Guild g LEFT JOIN ZendaWeb_GUILD_SETTINGS s ON s.GuildId=g.Number AND s.GuildName=g.G_Name AND s.MasterName=g.G_Master WHERE g.G_Name=?", ['SchemaFixture']],
    'country_parameter_types' => [$accountDatabase, 'SELECT TOP 0 ?, ? WHERE NOT EXISTS (SELECT 1 FROM '.ZendaWeb_ACCOUNT_COUNTRY.' WHERE account = ?)', ['SchemaFixture', 'ZZ', 'SchemaFixture']],
    'guild_profile_cast' => [$database, "SELECT TOP 0 COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM GuildMember gm WHERE gm.G_Name=g.G_Name) AS Members FROM Guild g LEFT JOIN ZendaWeb_GUILD_SETTINGS s ON s.GuildId=g.Number AND s.GuildName=g.G_Name AND s.MasterName=g.G_Master WHERE g.G_Name=CAST(? AS varchar(8))", ['Fixture']],
    'country_parameter_cast' => [$accountDatabase, 'SELECT TOP 0 CAST(? AS varchar(10)), CAST(? AS char(2)) WHERE NOT EXISTS (SELECT 1 FROM '.ZendaWeb_ACCOUNT_COUNTRY.' WHERE account = CAST(? AS varchar(10)))', ['Fixture', 'ZZ', 'Fixture']],
];
foreach($probes as $label => $probe) {
    $statement = $probe[0]->db->prepare($probe[1]);
    $ok = $statement !== false && $statement->execute($probe[2]);
    $info = $ok ? [] : ($statement === false ? $probe[0]->db->errorInfo() : $statement->errorInfo());
    $kind = 'none';
    foreach(['collation', 'Invalid column', 'Invalid object', 'permission', 'conversion', 'parameter'] as $candidate) if(stripos($info[2] ?? '', $candidate) !== false) $kind = $candidate;
    echo json_encode(['compile_only' => $label, 'ok' => $ok, 'sqlstate' => $info[0] ?? null, 'native_code' => $info[1] ?? null, 'category' => $kind]).PHP_EOL;
    if($statement !== false) $statement->closeCursor();
}

<?php
/** Reviewed, additive setup schemas. No application bootstrap or connection creation. */
class SetupSchema
{
    private $root;
    private $tableMappings;
    private $entries;
    private $kayitoSchema;
    private $coreTables = array(
        'ZendaWeb_BANS', 'ZendaWeb_BAN_LOG', 'ZendaWeb_BLOCKED_IP',
        'ZendaWeb_CREDITS_CONFIG', 'ZendaWeb_CREDITS_LOGS', 'ZendaWeb_CRON',
        'ZendaWeb_DOWNLOADS', 'ZendaWeb_FLA', 'ZendaWeb_NEWS',
        'ZendaWeb_PASSCHANGE_REQUEST', 'ZendaWeb_PAYPAL_TRANSACTIONS',
        'ZendaWeb_PLUGINS', 'ZendaWeb_REGISTER_ACCOUNT', 'ZendaWeb_VOTES',
        'ZendaWeb_VOTE_LOGS', 'ZendaWeb_VOTE_SITES', 'ZendaWeb_ACCOUNT_COUNTRY',
        'ZendaWeb_NEWS_TRANSLATIONS'
    );

    public function __construct($root = null, array $tableMappings = array(), ?array $kayitoSnapshot = null)
    {
        $this->root = rtrim($root === null ? dirname(__DIR__, 2) : $root, '/\\');
        $this->tableMappings = $tableMappings;
        foreach ($tableMappings as $source => $destination) {
            self::identifier($source);
            self::identifier($destination);
        }
        $this->entries = $this->definitions();
        if ($kayitoSnapshot !== null) {
            require_once __DIR__.'/SetupKayitoSchema.php';
            $this->kayitoSchema = new SetupKayitoSchema($kayitoSnapshot);
            $this->entries = array('kayito-accounts'=>$this->kayitoSchema->entry()) + $this->entries;
            $this->entries['core']['dependencies'][] = 'kayito-accounts';
        }
    }

    /** Keys are stable form values; source records the reviewed original SQL file. */
    public function manifest(): array
    {
        $entries = $this->entries;
        foreach ($entries as &$entry) {
            $entry['tables'] = array_map(array($this, 'tableName'), $entry['tables']);
        }
        unset($entry);
        return $entries;
    }

    /** Expand dependencies and keep creation order. Unknown IDs never reach SQL. */
    public function selectedIds(array $ids): array
    {
        $selected = array();
        $visit = function ($id) use (&$visit, &$selected) {
            if (!is_string($id) || !isset($this->entries[$id])) {
                throw new SetupSchemaException('An unknown schema was selected.');
            }
            if (isset($selected[$id])) return;
            $selected[$id] = true;
            foreach ($this->entries[$id]['dependencies'] as $dependency) $visit($dependency);
        };
        foreach ($ids as $id) $visit($id);
        return array_values(array_filter(array_keys($this->entries), static function ($id) use ($selected) {
            return isset($selected[$id]);
        }));
    }

    /** Return trusted SQL batches for review/testing without opening a connection. */
    public function batches(string $id): array
    {
        if (!isset($this->entries[$id])) throw new SetupSchemaException('An unknown schema was selected.');
        if ($id === 'kayito-accounts') return $this->kayitoSchema->batches();
        if ($id === 'core') {
            $batches = array();
            foreach ($this->coreTables as $name) {
                $table = $this->tableName($name);
                $sql = $this->read('install/sql/'.$name.'.sql');
                $sql = str_replace('PK_{TABLE_NAME}', $this->objectName('PK_'.$table), $sql);
                $sql = str_replace('{TABLE_NAME}', $table, $sql);
                $batches[] = "IF OBJECT_ID(N'dbo.".$table."', N'U') IS NULL\nBEGIN\n".$sql."\nEND;";
            }
            return $batches;
        }
        $sql = $this->read('install/sql/'.$this->entries[$id]['filename']);
        // The supplied dB handle owns the transaction for the whole script, including GO batches.
        // These two originals own transactions when used directly through dev/sql installers.
        if ($id === 'guilds') {
            $sql = preg_replace('/^\s*(?:BEGIN|COMMIT|ROLLBACK) TRANSACTION;\s*$/mi', '', $sql);
            foreach (array('Guild' => '_TBL_GUILD_', 'GuildMember' => '_TBL_GUILDMEMB_') as $name => $constant) {
                $mapped = $this->nativeName($name);
                $sql = str_replace("'dbo.".$name."'", "'dbo.".$mapped."'", $sql);
            }
            $sql = preg_replace('/RAISERROR\s*\(\s*\'Select the MuOnline database containing Guild and GuildMember\.\'\s*,\s*16\s*,\s*1\s*\)\s*;\s*(?:ROLLBACK\s+TRANSACTION;\s*)?RETURN;\s*/i', "PRINT 'Native dbo.Guild and dbo.GuildMember verified.';", $sql);
        }
        if ($id === 'xsolla') {
            $sql = preg_replace('/^\s*(?:BEGIN TRY|BEGIN TRANSACTION;|COMMIT TRANSACTION;)\s*$/mi', '', $sql);
            $sql = preg_replace('/\s*END TRY\s+BEGIN CATCH\s+IF XACT_STATE\(\) <> 0 ROLLBACK TRANSACTION;\s+THROW;\s+END CATCH;\s*\z/i', '', $sql);
        }
        $sql = preg_replace_callback('/\b(?:WEBENGINE|ZendaWeb)_[A-Z0-9_]+\b/', function ($match) {
            return $this->tableName($match[0]);
        }, $sql);
        $sql = $this->mappedConstraints($sql, $this->entries[$id]);
        $batches = self::splitBatches($sql);
        foreach ($batches as $batch) {
            if (preg_match('/^\s*USE\b|\bDROP\s+TABLE\b|\bTRUNCATE\s+TABLE\b/im', $batch)) {
                throw new SetupSchemaException('A bundled schema contains a forbidden database or table operation.');
            }
        }
        if (!$batches) throw new SetupSchemaException('A bundled schema is empty.');
        return $batches;
    }

    /** Presence/column metadata only: never selects accounts, balances, or reward rows. */
    public function inspect(array $connections, ?array $ids = null): array
    {
        $selected = $this->selectedIds($ids === null ? array_keys($this->entries) : $ids);
        $results = array();
        foreach ($selected as $id) {
            $entry = $this->entries[$id];
            $row = $this->result($id, 'checked', true, 'Schema metadata checked.');
            try {
                $row = array_merge($row, $this->inspectEntry($this->connection($connections, $entry['connection']), $entry, $connections));
            } catch (Throwable $error) {
                $row['success'] = false;
                $row['ready'] = false;
                $row['status'] = 'error';
                $row['message'] = $this->safeMessage($error, 'Could not inspect schema metadata. Check the selected database and permissions.');
            }
            $results[$id] = $row;
        }
        return $results;
    }

    /** Rebuild the complete website schema in one target transaction, never native accounts. */
    public function recreate(array $connections, string $confirmation): array
    {
        if ($confirmation !== 'RECREATE WEBSITE TABLES') throw new SetupSchemaException('Type RECREATE WEBSITE TABLES to confirm deletion of website records.');
        $ids = array_values(array_diff(array_keys($this->entries), array('kayito-accounts')));
        $tables = array();
        foreach ($ids as $id) {
            $entry = $this->entries[$id];
            if ($entry['connection'] !== 'ZendaWeb') throw new SetupSchemaException('Recreation is restricted to the website database.');
            $this->batches($id); // Validate every source before deleting anything.
            foreach ($entry['tables'] as $name) {
                $table = $this->tableName($name);
                if (!preg_match('/(?:^|_)(?:ZendaWeb|WEBENGINE)_/i', $table)) throw new SetupSchemaException('Recreation refuses mappings outside the website table namespace.');
                $tables[$table] = true;
            }
        }
        $database = $this->connection($connections, 'ZendaWeb');
        return $this->transaction($database, function ($database) use ($connections, $ids, $tables) {
            $this->execute($database, 'SET XACT_ABORT ON;');
            // Remove only internal FKs. External references deliberately cause rollback.
            $objects = array_map(static function ($table) { return "OBJECT_ID(N'dbo.".$table."', N'U')"; }, array_keys($tables));
            $list = implode(',', $objects);
            $this->execute($database, "DECLARE @drop nvarchar(max) = N''; SELECT @drop = @drop + N'ALTER TABLE ' + QUOTENAME(OBJECT_SCHEMA_NAME(parent_object_id)) + N'.' + QUOTENAME(OBJECT_NAME(parent_object_id)) + N' DROP CONSTRAINT ' + QUOTENAME(name) + N';' FROM sys.foreign_keys WHERE parent_object_id IN (".$list.") AND referenced_object_id IN (".$list."); EXEC sp_executesql @drop;");
            foreach (array_reverse(array_keys($tables)) as $table) $this->execute($database, "IF OBJECT_ID(N'dbo.".$table."', N'U') IS NOT NULL DROP TABLE [dbo].[".$table."];");
            foreach ($ids as $id) {
                foreach ($this->batches($id) as $batch) $this->execute($database, $batch);
                if (!$this->inspectEntry($database, $this->entries[$id], $connections)['ready']) throw new SetupSchemaException('Recreated schema verification failed; transaction rolled back.');
            }
            $results = array();
            foreach ($ids as $id) $results[$id] = $this->result($id, 'recreated', true, 'Website tables recreated; previous website records deleted.');
            return $results;
        });
    }

    /** Called only by an explicitly authenticated setup POST. Each script is atomic. */
    public function apply(array $connections, array $ids): array
    {
        $selected = $this->selectedIds($ids);
        // Verify every bundled file before any database mutation.
        $batches = array();
        foreach ($selected as $id) $batches[$id] = $this->batches($id);
        $results = array();
        foreach ($selected as $id) {
            $entry = $this->entries[$id];
            $blocked = false;
            foreach ($entry['dependencies'] as $dependency) {
                if (empty($results[$dependency]['success'])) $blocked = true;
            }
            if ($blocked) {
                $results[$id] = $this->result($id, 'blocked', false, 'A required schema failed. Fix it and rerun setup.');
                continue;
            }
            try {
                $database = $this->connection($connections, $entry['connection']);
                $targetConn = $id === 'guilds' ? $this->connection($connections, 'MuOnline') : $database;
                foreach ($entry['nativeRequirements'] as $name) {
                    $exists = isset($entry['nativeTypes'][$name])
                        ? $this->objectExists($targetConn, $this->nativeName($name), $entry['nativeTypes'][$name])
                        : $this->tableExists($targetConn, $this->nativeName($name), true);
                    if (!$exists) {
                        throw new SetupSchemaException('Required native table '.$name.' is missing; choose the database containing it.');
                    }
                }
                $before = $this->inspectEntry($database, $entry, $connections);
                $this->transaction($database, function ($database) use ($id, $entry, $batches, $connections) {
                    if ($id === 'kayito-accounts') $this->kayitoSchema->assertCurrent($database);
                    // Required for filtered indexes across SQL Server PDO driver defaults.
                    $this->execute($database, 'SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
                    foreach ($batches[$id] as $batch) $this->execute($database, $batch);
                    $after = $this->inspectEntry($database, $entry, $connections);
                    if (!$after['ready']) {
                        throw new SetupSchemaException('Schema verification found missing tables or columns. Existing incompatible tables need a reviewed migration.');
                    }
                });
                $exists = $id === 'core' && $before['ready'];
                $results[$id] = $this->result($id, $exists ? 'exists' : 'applied', true,
                    $exists ? 'Existing core tables preserved.' : 'Schema applied and verified; existing records preserved.');
            } catch (Throwable $error) {
                $results[$id] = $this->result($id, 'error', false,
                    $this->safeMessage($error, 'Schema failed and its transaction was rolled back. Check database permissions and compatibility.'));
            }
        }
        return $results;
    }

    /**
     * Registers the current tasks and leaves them enabled.
     *
     * A missing task row is created enabled, so the ticked setup option leaves a
     * working scheduler behind instead of a silent catalog. A row that already
     * exists keeps its name, interval, last-run value and checksum; only its
     * status is corrected, so a task that an earlier setup left paused starts
     * running. Task rows the installer does not own are never touched.
     */
    public function seedTasks(array $connections, array $ids, bool $enable = true): array
    {
        $selected = $this->selectedIds($ids);
        if (!$selected) return array();
        $database = $this->connection($connections, 'ZendaWeb');
        $table = '[dbo].['.$this->tableName('ZendaWeb_CRON').']';
        $results = array();
        foreach ($this->taskManifest($selected) as $file => $task) {
            try {
                $path = $this->root.'/includes/cron/'.$file;
                if (!is_file($path) || !is_readable($path)) throw new SetupSchemaException('A current task file is missing: '.$file.'.');
                $checksum = md5_file($path);
                if ($checksum === false) throw new SetupSchemaException('A current task checksum could not be read.');
                $state = $this->transaction($database, function ($database) use ($table, $file, $task, $checksum, $enable) {
                    $rows = $this->fetchAll($database, 'SELECT TOP 2 cron_id,cron_status FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE CAST(cron_file_run AS varchar(260))=CAST(? AS varchar(260))', array($file));
                    if (count($rows) > 1) throw new SetupSchemaException('Duplicate task rows require review: '.$file.'.');
                    if ($rows) {
                        if ($enable && (int)($rows[0]['cron_status'] ?? 0) !== 1) {
                            $this->execute($database, 'UPDATE '.$table.' SET cron_status=1 WHERE cron_id=?', array((int)$rows[0]['cron_id']));
                            return 'enabled';
                        }
                        return 'exists';
                    }
                    $this->execute($database, 'INSERT INTO '.$table.' (cron_name,cron_description,cron_file_run,cron_run_time,cron_status,cron_protected,cron_file_md5) VALUES (?,?,?,?,?,?,?)',
                        array($task['title'], $task['description'], $file, (string)$task['interval'], $enable ? 1 : 0, 0, $checksum));
                    return 'applied';
                });
                $results[$file] = array('id' => $file, 'title' => $task['title'], 'connection' => 'ZendaWeb', 'success' => true,
                    'status' => $state,
                    'message' => $state === 'applied' ? ($enable ? 'Registered and enabled.' : 'Registered disabled. Review and enable in AdminCP.')
                        : ($state === 'enabled' ? 'Existing task settings preserved and the task enabled.' : 'Existing task settings and checksum preserved.'));
            } catch (Throwable $error) {
                $results[$file] = array('id' => $file, 'title' => $task['title'], 'connection' => 'ZendaWeb', 'success' => false,
                    'status' => 'error', 'message' => $this->safeMessage($error, 'Task registration failed. Check scheduler schema and database permissions.'));
            }
        }
        return $results;
    }

    public function taskManifest(array $ids): array
    {
        $selected = $this->selectedIds($ids);
        if (!in_array('core', $selected, true)) return array();
        $tasks = array(
            'account_country.php' => array('Account countries', 60, 'Enriches account country cache using the existing task.'),
            'character_country.php' => array('Character countries', 300, 'Caches character countries.'),
            'online_characters.php' => array('Online characters', 300, 'Caches online character data.'),
            'server_info.php' => array('Server information', 300, 'Caches server statistics.'),
            'temporal_bans.php' => array('Temporary bans', 300, 'Lifts expired temporary bans using existing rules.')
        );
        if (in_array('rankings', $selected, true)) $tasks['rankings.php'] = array('Rankings snapshots', 60, 'Refreshes active custom rankings at their configured intervals.');
        if (in_array('lottery', $selected, true)) $tasks['lottery.php'] = array('Lottery draws', 60, 'Closes due lotteries through the existing service.');
        if (in_array('castle-siege', $selected, true)) $tasks['castle_siege.php'] = array('Castle Siege website sync', 60, 'Synchronizes website evidence through the existing Castle Siege service.');
        foreach ($tasks as $file => $task) $tasks[$file] = array('title' => $task[0], 'interval' => $task[1], 'description' => $task[2]);
        return $tasks;
    }

    /** GO is a client separator, recognized only outside quoted SQL/comments. */
    public static function splitBatches(string $sql): array
    {
        $lines = preg_split('/\r\n|\n|\r/', $sql);
        $batches = array(); $batch = ''; $state = ''; $depth = 0;
        foreach ($lines as $line) {
            if ($state === '' && preg_match('/^\s*GO(?:\s*--.*)?\s*$/i', $line)) {
                if (trim($batch) !== '') $batches[] = trim($batch);
                $batch = '';
                continue;
            }
            if ($state === '' && preg_match('/^\s*GO\s+\d+\b/i', $line)) throw new SetupSchemaException('Repeated GO batches are unsupported.');
            $batch .= $line."\n";
            $length = strlen($line);
            for ($i = 0; $i < $length; $i++) {
                $char = $line[$i]; $next = $i + 1 < $length ? $line[$i + 1] : '';
                if ($state === 'comment') {
                    if ($char === '/' && $next === '*') { $depth++; $i++; }
                    elseif ($char === '*' && $next === '/') { $depth--; $i++; if ($depth === 0) $state = ''; }
                } elseif ($state !== '') {
                    $end = $state === '[' ? ']' : $state;
                    if ($char === $end) { if ($next === $end) $i++; else $state = ''; }
                } elseif ($char === '-' && $next === '-') {
                    break;
                } elseif ($char === '/' && $next === '*') {
                    $state = 'comment'; $depth = 1; $i++;
                } elseif ($char === "'" || $char === '"' || $char === '[') $state = $char;
            }
        }
        if ($state !== '') throw new SetupSchemaException('A bundled schema contains an unfinished SQL quote or comment.');
        if (trim($batch) !== '') $batches[] = trim($batch);
        return $batches;
    }

    public function tableName(string $name): string
    {
        // Generated Kayito SQL owns fixed website object names, independent of legacy table overrides.
        if ($this->kayitoSchema && in_array($name, $this->kayitoSchema->entry()['tables'], true)) return $name;
        // NewRankings and newer ledgers intentionally use literal names in current runtime.
        if ($name === 'ZendaWeb_NEWRANKINGS' || $name === 'WEBENGINE_NEWRANKINGS') return $name;
        $legacy = strpos($name, 'ZendaWeb_') === 0 ? 'WEBENGINE_'.substr($name, 9) : $name;
        $modern = strpos($name, 'WEBENGINE_') === 0 ? 'ZendaWeb_'.substr($name, 10) : $name;
        $mapped = $this->tableMappings[$name]
            ?? $this->tableMappings[$modern]
            ?? $this->tableMappings[$legacy]
            ?? (defined($modern) ? constant($modern) : (defined($legacy) ? constant($legacy) : (defined($name) ? constant($name) : $name)));
        self::identifier($mapped);
        return $mapped;
    }

    private static function identifier($name): void
    {
        if (!is_string($name) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D', $name)) {
            throw new SetupSchemaException('A configured setup table identifier is invalid.');
        }
    }

    private function read(string $relative): string
    {
        $candidates = array(
            $this->root.'/'.$relative,
            $this->root.'/'.str_replace('install/sql/custom/', 'install/sql/', $relative),
            $this->root.'/'.str_replace('install/sql/kayito/', 'install/sql/', $relative),
            $this->root.'/'.str_replace('.txt', '.sql', $relative),
            $this->root.'/'.str_replace('.sql', '.txt', $relative),
            $this->root.'/'.str_replace('ZendaWeb_', 'WEBENGINE_', $relative),
            $this->root.'/'.str_replace('WEBENGINE_', 'ZendaWeb_', $relative),
        );
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) {
            throw new SetupSchemaException('A bundled setup SQL file is missing. Restore the complete install folder.');
        }
        $contents = file_get_contents($path);
        if ($contents === false || trim($contents) === '') throw new SetupSchemaException('A bundled setup SQL file could not be read.');
        return preg_replace('/^\xEF\xBB\xBF/', '', $contents);
    }

    private function connection(array $connections, string $name)
    {
        if ($name === 'ZendaWeb') {
            if (isset($connections['ZendaWeb']) && is_object($connections['ZendaWeb']) && empty($connections['ZendaWeb']->dead)) {
                return $connections['ZendaWeb'];
            }
            $name = 'Me_MuOnline';
        }
        if (!isset($connections[$name]) || !is_object($connections[$name]) || !empty($connections[$name]->dead)) {
            throw new SetupSchemaException('The selected '.$name.' database connection is unavailable.');
        }
        return $connections[$name];
    }

    private function transaction($database, callable $operation)
    {
        if (!method_exists($database, 'transaction')) throw new SetupSchemaException('The website database transaction helper is unavailable.');
        if (isset($database->db) && method_exists($database->db, 'inTransaction') && $database->db->inTransaction()) {
            throw new SetupSchemaException('Setup must own its database transaction.');
        }
        return $database->transaction($operation);
    }

    private function execute($database, string $sql, array $params = array())
    {
        if (method_exists($database, 'executeTypedOrFail')) return $database->executeTypedOrFail($sql, $params);
        if (method_exists($database, 'executeOrFail')) return $database->executeOrFail($sql, $params);
        throw new SetupSchemaException('The website strict database helper is unavailable.');
    }

    private function fetchOne($database, string $sql, array $params): array
    {
        $row = method_exists($database, 'fetchOneTypedOrFail') ? $database->fetchOneTypedOrFail($sql, $params) : $database->fetchOneOrFail($sql, $params);
        if (!is_array($row)) throw new SetupSchemaException('The website database returned an invalid metadata result.');
        return $row;
    }

    private function fetchAll($database, string $sql, array $params): array
    {
        $rows = method_exists($database, 'fetchAllTypedOrFail') ? $database->fetchAllTypedOrFail($sql, $params) : $database->fetchAllOrFail($sql, $params);
        if (!is_array($rows)) throw new SetupSchemaException('The website database returned an invalid metadata result.');
        return $rows;
    }

    private function tableExists($database, string $name, bool $allowView = false): bool
    {
        $row = $allowView
            ? $this->fetchOne($database, "SELECT COALESCE(OBJECT_ID(?, 'U'),OBJECT_ID(?, 'V')) AS object_id", array('dbo.'.$name,'dbo.'.$name))
            : $this->fetchOne($database, "SELECT OBJECT_ID(?, 'U') AS object_id", array('dbo.'.$name));
        return !empty($row['object_id']);
    }

    private function objectExists($database, string $name, string $type): bool
    {
        if (!in_array($type, array('U','V','P','TR'), true)) throw new SetupSchemaException('An invalid setup object type was requested.');
        $row = $this->fetchOne($database, 'SELECT OBJECT_ID(?, ?) AS object_id', array('dbo.'.$name,$type));
        return !empty($row['object_id']);
    }

    private function nativeName(string $name): string
    {
        $constant = array('Guild' => '_TBL_GUILD_', 'GuildMember' => '_TBL_GUILDMEMB_')[$name] ?? '';
        $mapped = $this->tableMappings[$constant] ?? ($constant !== '' && defined($constant) ? constant($constant) : $name);
        self::identifier($mapped);
        return $mapped;
    }

    private function inspectEntry($database, array $entry, ?array $connections = null): array
    {
        $tables = array(); $nativeTables = array(); $ready = true;
        $isGuilds = ($entry['id'] ?? '') === 'guilds';
        $targetConn = $isGuilds && $connections ? $this->connection($connections, 'MuOnline') : $database;
        $connName = $isGuilds ? 'MuOnline' : $entry['connection'];
        foreach ($entry['nativeRequirements'] as $name) {
            $mapped = $this->nativeName($name);
            $exists = isset($entry['nativeTypes'][$name])
                ? $this->objectExists($targetConn, $mapped, $entry['nativeTypes'][$name])
                : $this->tableExists($targetConn, $mapped, true);
            $nativeTables[$name] = array('mapped' => $mapped, 'connection' => $connName, 'exists' => $exists);
            if (!$exists) $ready = false;
        }
        foreach ($entry['tables'] as $name) {
            $mapped = $this->tableName($name);
            $exists = isset($entry['objectTypes'][$name])
                ? $this->objectExists($database, $mapped, $entry['objectTypes'][$name])
                : $this->tableExists($database, $mapped);
            $missing = array();
            if ($exists) {
                foreach ($entry['columns'][$name] ?? array() as $column) {
                    $row = $this->fetchOne($database, 'SELECT COL_LENGTH(?, ?) AS column_length', array('dbo.'.$mapped, $column));
                    if (!isset($row['column_length'])) $missing[] = $column;
                }
            }
            $tables[$mapped] = array('exists' => $exists, 'missing_columns' => $missing);
            if (!$exists || $missing) $ready = false;
        }
        $result = array('ready' => $ready, 'tables' => $tables, 'native_tables' => $nativeTables);
        if (isset($entry['modules'])) {
            $result['modules'] = array();
            foreach ($entry['modules'] as $name=>$type) {
                $exists = $this->objectExists($database, $name, $type);
                $result['modules'][$name] = array('exists'=>$exists,'type'=>$type);
                if (!$exists) $result['ready'] = false;
            }
        }
        return $result;
    }

    private function safeMessage(Throwable $error, string $fallback): string
    {
        return $error instanceof SetupSchemaException ? $error->getMessage() : $fallback;
    }

    private function result(string $id, string $status, bool $success, string $message): array
    {
        return array('id' => $id, 'title' => $this->entries[$id]['title'], 'connection' => $this->entries[$id]['connection'],
            'status' => $status, 'success' => $success, 'message' => $message);
    }

    private function definitions(): array
    {
        $specs = array(
            'core' => array('Core website tables', 'ZendaWeb', '', $this->coreTables, array(), 'Creates absent WebEngine core tables and preserves existing rows.'),
            'vipshop' => array('Store orders', 'ZendaWeb', '1 - WEBENGINE VIPSHOP.sql', array('ZendaWeb_VIPSHOP_ORDERS'), array('core'), 'Store purchase ledger and indexes. Native currency columns are never added.'),
            'voteshop' => array('Community Points', 'ZendaWeb', '2 - WEBENGINE VOTESHOP.sql', array('ZendaWeb_VOTESHOP_VOTE_LOG','ZendaWeb_VOTESHOP_POINTS','ZendaWeb_VOTESHOP_REDEMPTIONS'), array('core'), 'Vote history, website points storage and reward delivery ledger.'),
            'support' => array('Support tickets', 'ZendaWeb', '3 - SUPPORT TICKET.sql', array('ZendaWeb_SUPPORT_TICKETS','ZendaWeb_SUPPORT_TICKET_REPLIES'), array('core'), 'Website support inbox tables.'),
            'rankings' => array('Custom rankings', 'ZendaWeb', '4 - NEW RANKINGS.sql', array('ZendaWeb_NEWRANKINGS'), array('core'), 'Current rankings definition table; its runtime uses the literal table name.'),
            'guilds' => array('Guilds website ledgers', 'ZendaWeb', '5 - WEBENGINE GUILDS.sql', array('ZendaWeb_GUILD_SETTINGS','ZendaWeb_GUILD_REQUESTS','ZendaWeb_GUILD_CHAT','ZendaWeb_GUILD_AUDIT'), array('core'), 'Website recruitment, chat and audit tables; native Guild/GuildMember must exist.'),
            'tebex' => array('Tebex order fields', 'ZendaWeb', '6 - WEBENGINE VIPSHOP TEBEX.sql', array('ZendaWeb_VIPSHOP_ORDERS'), array('vipshop'), 'Adds missing Tebex checkout fields to the order ledger.'),
            'character' => array('Character actions', 'ZendaWeb', '7 - WEBENGINE CHARACTER.sql', array('ZendaWeb_CHARACTER_ACTIONS'), array('core'), 'Website character action history.'),
            'social' => array('Social share claims', 'ZendaWeb', '8 - WEBENGINE SOCIAL SHARES.sql', array('ZendaWeb_SOCIAL_SHARES'), array('voteshop'), 'Adds claim history and upgrades only the documented legacy points/platform checks.'),
            'discord' => array('Discord account links', 'ZendaWeb', '9 - WEBENGINE DISCORD LINKS.sql', array('ZendaWeb_DISCORD_LINKS'), array('voteshop'), 'Permanent link history and identity protection trigger; no Discord tokens stored.'),
            'community-currencies' => array('Community currency history fields', 'ZendaWeb', '10 - WEBENGINE COMMUNITY CURRENCIES.sql', array('ZendaWeb_VOTESHOP_VOTE_LOG','ZendaWeb_VOTESHOP_REDEMPTIONS'), array('voteshop'), 'Adds missing saved currency fields to existing community history tables.'),
            'commerce-currencies' => array('Currency log identifiers', 'ZendaWeb', '11 - WEBENGINE COMMERCE CURRENCIES.sql', array('ZendaWeb_CREDITS_LOGS'), array('core'), 'Widens short existing currency log owner identifiers for supported email owners.'),
            'xsolla' => array('Xsolla evidence ledgers', 'ZendaWeb', '12 - WEBENGINE XSOLLA.sql', array('ZendaWeb_XSOLLA_ORDERS','ZendaWeb_XSOLLA_EVENTS'), array('vipshop'), 'Payment evidence and idempotency ledgers. No provider settings are enabled.'),
            'gifts-market' => array('Gift codes and character market', 'ZendaWeb', '13 - WEBENGINE GIFTS AND CHARACTER MARKET.sql', array('ZendaWeb_GIFT_CODES_V2','ZendaWeb_GIFT_REDEMPTIONS_V2','ZendaWeb_CHARACTER_MARKET_V2'), array('core'), 'Current versioned website ledgers, preserving older gift-code plugin tables.'),
            'lottery' => array('Lottery ledgers', 'ZendaWeb', '14 - WEBENGINE LOTTERY.sql', array('ZendaWeb_LOTTERIES','ZendaWeb_LOTTERY_ENTRIES','ZendaWeb_LOTTERY_AWARDS','ZendaWeb_LOTTERY_AUDIT'), array('core'), 'Lottery definitions, participation, awards and audit history.'),
            'castle-siege' => array('Castle Siege website ledgers', 'ZendaWeb', '15 - WEBENGINE CASTLE SIEGE.sql', array('ZendaWeb_CASTLE_SIEGE_CYCLES','ZendaWeb_CASTLE_SIEGE_AWARDS','ZendaWeb_CASTLE_SIEGE_REGISTRATIONS','ZendaWeb_CASTLE_SIEGE_AUDIT'), array('core'), 'Website evidence, account claims, requests and audit. Game state is preserved.'),
            'commerce-core' => array('Commerce Core & Player Market', 'ZendaWeb', '16 - WEBENGINE COMMERCE CORE.sql', array('ZendaWeb_core_migrations','ZendaWeb_core_config','ZendaWeb_item_catalog_versions','ZendaWeb_item_catalog','ZendaWeb_item_locks','ZendaWeb_currencies','ZendaWeb_transactions','ZendaWeb_delivery_queue','ZendaWeb_recipes','ZendaWeb_recipe_components','ZendaWeb_audit_logs','ZendaWeb_market_listings','ZendaWeb_webshop_categories','ZendaWeb_webshop_items','ZendaWeb_webshop_packages','ZendaWeb_webshop_package_items','ZendaWeb_webshop_orders_log'), array('core'), 'Universal commerce transactional outbox, warehouse escrow locks, recipe synthesizer, player item marketplace and data-driven webshop.'),
            'battlepass' => array('BattlePass Altar of Ascension', 'ZendaWeb', '17 - WEBENGINE BATTLEPASS.sql', array('ZendaWeb_BATTLEPASS_ACCOUNTS','ZendaWeb_BATTLEPASS_TIERS','ZendaWeb_BATTLEPASS_LOGS'), array('core'), 'Seasonal tracks, level progression, tier claim ledgers, and character sacrifice transaction logs.')
        );
        $entries = array();
        foreach ($specs as $id => $spec) {
            $entries[$id] = array('id' => $id, 'title' => $spec[0], 'connection' => $spec[1], 'filename' => $spec[2],
                'source' => $id === 'core' ? 'install/sql/*.sql' : 'install/sql/'.$spec[2], 'tables' => $spec[3],
                'dependencies' => $spec[4], 'description' => $spec[5], 'nativeRequirements' => $id === 'guilds' ? array('Guild','GuildMember') : array(), 'columns' => array());
            if ($id !== 'core') {
                $path = $this->root.'/install/sql/'.$spec[2];
                // Source absence is reported by apply() before its first mutation.
                if (is_file($path) && is_readable($path)) {
                    foreach ($this->creationColumns($this->read('install/sql/'.$spec[2])) as $table => $columns) {
                        if (in_array($table, $spec[3], true)) $entries[$id]['columns'][$table] = $columns;
                    }
                }
            }
        }
        $entries['tebex']['columns']['ZendaWeb_VIPSHOP_ORDERS'] = array('tebex_binding','tebex_basket','tebex_checkout_url');
        foreach ($entries['community-currencies']['tables'] as $table) $entries['community-currencies']['columns'][$table] = array('credit_reference','credit_name');
        // Core shapes can be verified without inventing migrations for incompatible existing tables.
        foreach ($this->coreTables as $table) {
            $sql = $this->read('install/sql/'.$table.'.sql');
            preg_match_all('/^\s*\[([A-Za-z_][A-Za-z0-9_]*)\]\s*\[[A-Za-z]+\]/m', $sql, $matches);
            $entries['core']['columns'][$table] = $matches[1];
        }
        return $entries;
    }

    /** Finite trusted CREATE definitions, used only for metadata shape verification. */
    private function creationColumns(string $sql): array
    {
        $definitions = array();
        preg_match_all('/\bCREATE\s+TABLE\s+(?:\[?dbo\]?\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s*\(/i', $sql, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($matches as $match) {
            $offset = $match[0][1] + strlen($match[0][0]);
            $depth = 1; $quoted = false; $body = ''; $length = strlen($sql);
            for ($i = $offset; $i < $length; $i++) {
                $char = $sql[$i];
                if ($char === "'") {
                    if ($quoted && ($sql[$i + 1] ?? '') === "'") { $body .= "''"; $i++; continue; }
                    $quoted = !$quoted;
                }
                if (!$quoted && $char === '(') $depth++;
                if (!$quoted && $char === ')') { $depth--; if ($depth === 0) break; }
                $body .= $char;
            }
            if ($depth !== 0 || $quoted) throw new SetupSchemaException('A bundled table definition is incomplete.');
            $body = preg_replace('/--[^\r\n]*|\/\*.*?\*\//s', '', $body);
            preg_match_all('/(?:^|[,\r\n])\s*\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s+\[?(?:int|bigint|tinyint|smallint|bit|varchar|nvarchar|char|text|decimal|datetime2?|float|varbinary|binary|money|smallmoney|numeric)\b/i', $body, $fields);
            $definitions[$match[1][0]] = array_values(array_unique($fields[1]));
        }
        return $definitions;
    }

    private function objectName(string $name): string
    {
        return strlen($name) <= 128 ? $name : substr($name, 0, 103).'_'.substr(hash('sha256', $name), 0, 24);
    }

    /** Schema-scoped constraints must not collide with another prefixed installation. */
    private function mappedConstraints(string $sql, array $entry): string
    {
        $changes = array(); $prefix = null;
        foreach ($entry['tables'] as $table) {
            $mapped = $this->tableName($table);
            if ($mapped === $table) continue;
            $changes[] = $table.'='.$mapped;
            $legacy = strpos($table, 'ZendaWeb_') === 0 ? 'WEBENGINE_'.substr($table, 9) : $table;
            $candidate = substr($mapped, -strlen($table)) === $table ? substr($mapped, 0, -strlen($table)) : (substr($mapped, -strlen($legacy)) === $legacy ? substr($mapped, 0, -strlen($legacy)) : '');
            if ($prefix === null) $prefix = $candidate;
            elseif ($prefix !== $candidate) $prefix = '';
        }
        if (!$changes) return $sql;
        if ($prefix === null || $prefix === '') $prefix = 'SETUP_'.substr(hash('sha256', implode('|', $changes)), 0, 12).'_';
        preg_match_all('/\bCONSTRAINT\s+\[?([A-Za-z_][A-Za-z0-9_]*)\]?/i', $sql, $matches);
        $names = array();
        foreach (array_unique($matches[1]) as $name) $names[$name] = $this->objectName($prefix.$name);
        if (!$names) return $sql;
        $pattern = '/\b(?:'.implode('|', array_map(static function ($name) { return preg_quote($name, '/'); }, array_keys($names))).')\b/';
        return preg_replace_callback($pattern, static function ($match) use ($names) { return $names[$match[0]]; }, $sql);
    }
}

class SetupSchemaException extends RuntimeException {}

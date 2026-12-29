<?php
/** Preserve custom settings, reject stale saves and retain private recovery copies. */
final class SetupConfig
{
    /** Values that belong in the private secret file, never in the shared configuration. */
    const SECRET_KEYS = array('SQL_DB_USER','SQL_DB_PASS','SQL_SHA256_SALT','cron_api_key');
    private $directory;
    public function __construct($root) { $this->directory = rtrim($root, '/\\').'/includes/config'; }
    private function secretPath() { return $this->directory.'/private/environment.json'; }
    public function readSecrets()
    {
        $path = $this->secretPath();
        if (!is_file($path)) return array();
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : array();
    }
    private function writeSecrets(array $secrets)
    {
        $all = $this->readSecrets();
        foreach ($secrets as $key=>$value) $all[(string)$key] = (string)$value;
        $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        $directory = dirname($this->secretPath());
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('Cannot create the private configuration directory.');
        $this->replace($this->secretPath(), $json);
    }    private function path($name)
    {
        if (!in_array($name, array('webengine','vipshop','voteshop','commerce-core'), true)) throw new InvalidArgumentException('Unknown setup configuration.');
        return $this->directory.'/'.$name.'.json';
    }
    public function read($name)
    {
        $path = $this->path($name);
        if (!is_file($path)) return array();
        $json = @file_get_contents($path);
        $data = json_decode((string)$json, true);
        if (!is_array($data)) throw new RuntimeException('Configuration is invalid. Restore its private backup before using setup.');
        return $data;
    }
    public function defaults()
    {
        $data = json_decode((string)@file_get_contents($this->directory.'/webengine.json.default'), true);
        if (!is_array($data)) $data = array();
        $data = array_replace(array(
            'system_active'=>false, 'webengine_cms_installed'=>false,
            'server_name'=>'MuOnline', 'website_title'=>'MuOnline', 'website_template'=>'default',
            'SQL_DB_HOST'=>'', 'SQL_DB_PORT'=>'1433', 'SQL_DB_NAME'=>'', 'SQL_DB_2_NAME'=>'',
            'SQL_DB_3_NAME'=>'', 'SQL_DB_WEB_NAME'=>'', 'SQL_DB_USER'=>'', 'SQL_DB_PASS'=>'',
            'SQL_USE_2_DB'=>false, 'SQL_USE_3_DB'=>false, 'SQL_USE_WEB_DB'=>false,
            'SQL_PDO_DRIVER'=>'1', 'SQL_ENABLE_MD5'=>false, 'SQL_PASSWORD_ENCRYPTION'=>'none',
            'SQL_SHA256_SALT'=>'', 'server_files'=>'', 'username_min_len'=>4, 'username_max_len'=>10,
            'password_min_len'=>4, 'password_max_len'=>10
        ), $data);
        // Older cleanup versions erased password limits in the template as well.
        foreach (array('username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>10) as $key=>$fallback) {
            if (!isset($data[$key]) || (is_string($data[$key]) && trim($data[$key]) === '')) $data[$key] = $fallback;
        }
        unset($data['admins']);
        $data['cron_api_key'] = bin2hex(random_bytes(32));
        return $data;
    }
    /** Missing/empty deployments need operational defaults, not template credentials. */
    public function baseline()
    {
        $defaults = $this->defaults();
        foreach (array('SQL_DB_HOST','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_WEB_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_SHA256_SALT','server_files') as $key) $defaults[$key] = '';
        $current = $this->read('webengine');
        // Old installations may define only the historical MD5 flag.
        if (!array_key_exists('SQL_PASSWORD_ENCRYPTION', $current) && !empty($current['SQL_ENABLE_MD5'])) $defaults['SQL_PASSWORD_ENCRYPTION'] = 'wzmd5';
        $result = array_replace($defaults, $current);
        foreach (array('SQL_DB_PORT','SQL_PDO_DRIVER','SQL_PASSWORD_ENCRYPTION','username_min_len','username_max_len','password_min_len','password_max_len') as $key) if (!isset($result[$key]) || $result[$key] === '') $result[$key] = $defaults[$key];
        if (isset($result['game_autodraft']['active'])) {
            try {
                \WebEngine\Backend\Game\AutoDraftRuntime::validate($result['game_autodraft']['active']);
            } catch (\Throwable $e) {
                unset($result['game_autodraft']);
            }
        }
        return $result;
    }
    public function revision($name)
    {
        $path = $name === 'environment' ? $this->secretPath() : $this->path($name);
        return is_file($path) ? hash_file('sha256', $path) : 'missing';
    }
    public function revisions()
    {
        $result = array(); foreach (array('webengine','vipshop','voteshop','commerce-core','environment') as $name) $result[$name] = $this->revision($name);
        return $result;
    }
    public function assertRevisions(array $expected)
    {
        foreach ($expected as $name=>$revision) if ($this->revision($name) !== $revision) throw new RuntimeException('Configuration changed since setup started. Start over to reload the latest settings.');
    }
    public function save(array $patches, array $expected)
    {
        $names = array_keys($patches); sort($names); $locks = array(); $old = array(); $written = array();
        $secretBefore = null; $secretChanged = false; $secretExisted = false;
        $backupDirectory = $this->directory.'/setup-backups/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6));
        try {
            foreach ($names as $name) {
                $path = $this->path($name); $lock = @fopen($path.'.lock', 'c');
                if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock configuration for saving.');
                $locks[] = $lock;
            }
            $this->assertRevisions($expected);
            if (in_array('webengine', $names, true)) {
                $private = dirname($this->secretPath());
                if (!is_dir($private) && !@mkdir($private, 0700, true) && !is_dir($private)) throw new RuntimeException('Cannot create private credential storage.');
                $secretLock = @fopen($this->secretPath().'.lock', 'c');
                if (!$secretLock || !flock($secretLock, LOCK_EX)) throw new RuntimeException('Cannot lock private credentials.');
                $locks[] = $secretLock;
                $secretExisted = is_file($this->secretPath());
                $secretBefore = $secretExisted ? @file_get_contents($this->secretPath()) : null;
                if ($secretExisted && (!is_string($secretBefore) || !is_array(json_decode($secretBefore, true)))) throw new RuntimeException('Private credentials are invalid. Restore the private backup before continuing.');
            }
            $encoded = array();
            $pendingSecrets = array();
            foreach ($names as $name) {
                $path = $this->path($name); $old[$name] = is_file($path) ? file_get_contents($path) : null;
                $current = $this->read($name);
                if ($name === 'webengine' && !$current) $current = $this->defaults();
                $merged = array_replace($current, $patches[$name]);
                if ($name === 'webengine') {
                    // Secrets are stored apart from the shared configuration file.
                    $secrets = array();
                    foreach (self::SECRET_KEYS as $key) {
                        if (!array_key_exists($key, $merged)) continue;
                        if (getenv('WEBENGINE_'.$key) !== false) { $merged[$key] = ''; continue; }
                        // Blank shared-config placeholders must not erase existing private secrets.
                        if (array_key_exists($key, $patches[$name]) || (string)$merged[$key] !== '' || !array_key_exists($key, $this->readSecrets())) $secrets[$key] = (string) $merged[$key];
                        $merged[$key] = '';
                    }
                    $pendingSecrets = $secrets;
                }
                $encoded[$name] = json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;            }
            if (!@mkdir($backupDirectory, 0700, true)) throw new RuntimeException('Cannot create private setup backups.');
            foreach ($old as $name=>$contents) if ($contents !== null) {
                $backupPath = $backupDirectory.'/'.$name.'.json';
                if (@file_put_contents($backupPath, $contents, LOCK_EX) !== strlen($contents)) throw new RuntimeException('Cannot back up configuration. No settings were changed.');
                @chmod($backupPath, 0600);
            }
            if ($secretExisted) {
                $secretBackup = $backupDirectory.'/environment.json';
                if (@file_put_contents($secretBackup, $secretBefore, LOCK_EX) !== strlen($secretBefore)) throw new RuntimeException('Cannot back up private credentials. No settings were changed.');
                @chmod($secretBackup, 0600);
            }
            if ($pendingSecrets) { $secretChanged = true; $this->writeSecrets($pendingSecrets); }
            foreach ($encoded as $name=>$json) { $this->replace($this->path($name), $json); $written[] = $name; }
            return $backupDirectory;
        } catch (Throwable $error) {
            if ($secretChanged) {
                try {
                    if ($secretExisted) $this->replace($this->secretPath(), $secretBefore);
                    elseif (is_file($this->secretPath()) && !@unlink($this->secretPath())) throw new RuntimeException('Cannot restore private credentials.');
                } catch (Throwable $restoreError) { throw new RuntimeException('Credential rollback failed. Restore the private setup backup before continuing.'); }
            }
            foreach (array_reverse($written) as $name) {
                try { if ($old[$name] === null) @unlink($this->path($name)); else $this->replace($this->path($name), $old[$name]); }
                catch (Throwable $restoreError) { throw new RuntimeException('A settings write and its rollback failed. Restore the private setup backup before continuing.'); }
            }
            throw $error;
        } finally { foreach ($locks as $lock) { flock($lock, LOCK_UN); fclose($lock); } }
    }
    private function replace($path, $contents)
    {
        $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        if (@file_put_contents($temp, $contents, LOCK_EX) !== strlen($contents)) { @unlink($temp); throw new RuntimeException('Cannot write configuration.'); }
        @chmod($temp, 0600);
        if (!@rename($temp, $path)) { @unlink($temp); throw new RuntimeException('Cannot replace configuration.'); }
    }
}

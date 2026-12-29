<?php
/** Explicit local deployment reset. Never loads application configuration or opens SQL. */
final class SetupSanitizer
{
    private $root;
    public function __construct($root) { $this->root = rtrim($root, '/\\'); }
    private function scrub(array $data): array
    {
        foreach ($data as $key=>$value) {
            // Validation limits describe passwords; they are not credentials.
            if (in_array($key, array('password_min_len','password_max_len','username_min_len','username_max_len'), true)) continue;
            // Database schema mappings and autodraft contracts contain table/column definitions, not secrets.
            if ($key === 'game_autodraft' || $key === 'mappings' || $key === 'catalog' || $key === 'storage' || (is_string($key) && preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D', $key))) {
                continue;
            }
            if (preg_match('/password|passwd|secret|token|api[_-]?key|private[_-]?key|salt|SQL_DB_|database|smtp|merchant|client[_-]?id|webhook|email|admins/i', (string)$key)) {
                $data[$key] = is_array($value) ? array() : (is_bool($value) ? false : '');
            } elseif (is_array($value)) $data[$key] = $this->scrub($value);
        }
        return $data;
    }
    private function removeTree($path): void
    {
        if (is_link($path)) throw new RuntimeException('Cleanup refuses symbolic links.');
        if (is_dir($path)) {
            foreach (new DirectoryIterator($path) as $file) if (!$file->isDot()) $this->removeTree($file->getPathname());
            if (!@rmdir($path)) throw new RuntimeException('Could not remove a private recovery directory.');
        } elseif (file_exists($path) && !@unlink($path)) throw new RuntimeException('Could not remove a private recovery file.');
    }
    public function clear(string $confirmation): array
    {
        if ($confirmation !== 'CLEAR SENSITIVE DATA') throw new InvalidArgumentException('Type CLEAR SENSITIVE DATA to confirm cleanup.');
        require_once dirname(__DIR__, 2).'/includes/setup-maintenance.php';
        $directory = $this->root.'/includes/config';
        if (is_link($this->root.'/includes') || is_link($directory)) throw new RuntimeException('Cleanup refuses linked configuration directories.');
        $writes = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen(str_replace('\\', '/', $directory)) + 1);
            if (strpos($relative, 'setup-backups/') === 0 || strpos($relative, 'private/') === 0 || $relative === 'setup-access.json') continue;
            if ($file->isLink()) throw new RuntimeException('Cleanup refuses symbolic links.');
            if (!preg_match('/\.json(?:\.default)?$/i', $path)) continue;
            $raw = file_get_contents($path);
            $data = json_decode($raw, true);
            // Corrupt configuration is deliberately reset only by this confirmed action.
            $data = is_array($data) ? $this->scrub($data) : array();
            if (in_array($relative, array('vipshop.json','voteshop.json','commerce-core.json'), true)) $data = array();
            if ($relative === 'webengine.json' || $relative === 'webengine.json.default') {
                $data['admins'] = array(); $data['system_active'] = false; $data['webengine_cms_installed'] = false;
                $data['SQL_USE_2_DB'] = false; $data['SQL_USE_3_DB'] = false; $data['SQL_USE_WEB_DB'] = false;
                $data['SQL_DB_PORT'] = '1433'; $data['SQL_PDO_DRIVER'] = '1';
                $data['SQL_PASSWORD_ENCRYPTION'] = 'none'; $data['SQL_ENABLE_MD5'] = false;
                unset($data['server_modes'], $data['game_autodraft']); $data['server_files'] = '';
            }
            $writes[$path] = json_encode($data ?: new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        }
        // Fail closed before any sensitive settings are cleared, including partial failure.
        SetupMaintenance::enable($this->root);
        $websitePath = str_replace('\\', '/', $directory).'/webengine.json';
        if (!isset($writes[$websitePath])) {
            $writes[$websitePath] = json_encode(array('system_active'=>false, 'webengine_cms_installed'=>false, 'admins'=>array()), JSON_PRETTY_PRINT).PHP_EOL;
        }
        // Do not create recovery copies of the secrets being explicitly erased.
        foreach ($writes as $path=>$json) {
            $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
            if (@file_put_contents($temp, $json, LOCK_EX) !== strlen($json)) { @unlink($temp); throw new RuntimeException('Cleanup could not write configuration; some files may already be cleared.'); }
            @chmod($temp, 0600);
            if (!@rename($temp, $path)) { @unlink($temp); throw new RuntimeException('Cleanup could not replace configuration; some files may already be cleared.'); }
        }
        foreach (array('includes/config/private/environment.json','includes/config/setup-backups','includes/cache/setup-sessions') as $relative) $this->removeTree($this->root.'/'.$relative);
        return array_keys($writes);
    }
}
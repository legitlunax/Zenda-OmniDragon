<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;
use WebEngine\Backend\Support\SafePath;
final class Repository
{
    private const ENV_KEYS = ['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_WEB_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT','SQL_USE_2_DB','SQL_USE_3_DB','SQL_USE_WEB_DB'];
    private const ENV_KEY_SET = ['SQL_DB_HOST'=>true,'SQL_DB_PORT'=>true,'SQL_DB_NAME'=>true,'SQL_DB_2_NAME'=>true,'SQL_DB_3_NAME'=>true,'SQL_DB_WEB_NAME'=>true,'SQL_DB_USER'=>true,'SQL_DB_PASS'=>true,'SQL_PDO_DRIVER'=>true,'SQL_SHA256_SALT'=>true,'SQL_USE_2_DB'=>true,'SQL_USE_3_DB'=>true,'SQL_USE_WEB_DB'=>true];
    /** Values that belong in the private secret file, never in the shared configuration. */
    private const SECRET_KEYS = ['SQL_DB_USER','SQL_DB_PASS','SQL_SHA256_SALT','cron_api_key'];
    private const SECRET_FILE = 'private/environment.json';
    private string $directory;
    private array $cache = [];
    private int $generation = 0;
    private static array $secretCache = [];
    public function __construct(string $directory) { $this->directory = rtrim($directory, '/\\'); }
    public function generation(): int { return $this->generation; }
    /**
     * The directory this configuration lives in.
     */
    public function directory(): string { return $this->directory; }
    /**
     * The path of a cache file that belongs to this configuration.
     *
     * The cache is the sibling of the configuration directory, so evidence
     * produced under one configuration never lands in the cache of another
     * one. A fixture that works on a temporary configuration therefore never
     * writes into the cache of the installed deployment.
     */
    public function cacheFile(string $name): string
    {
        SafePath::name($name);
        return dirname($this->directory) . '/cache/' . $name;
    }
    public function json(string $name, ?array $default = null): array
    {
        SafePath::name($name); $key = 'json:' . $name;
        if (array_key_exists($key, $this->cache)) return $this->cache[$key];
        $path = $this->directory . '/' . $name . '.json';
        if (!is_file($path)) { if ($default !== null) return $default; throw new \RuntimeException('Configuration file is missing: ' . $name); }
        $raw = file_get_contents($path);
        if ($raw === false) throw new \RuntimeException('Configuration cannot be read: ' . $name);
        try { $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new \RuntimeException('Configuration contains invalid JSON: ' . $name, 0, $e); }
        if (!is_array($data)) throw new \RuntimeException('Configuration must be a JSON object or array: ' . $name);
        return $this->cache[$key] = $data;
    }
    public function xml(string $name, bool $module = true): ?array
    {
        SafePath::name($name); $key = ($module ? 'module:' : 'xml:') . $name;
        if (array_key_exists($key, $this->cache)) return $this->cache[$key];
        $path = $this->directory . ($module ? '/modules/' : '/') . $name . '.xml';
        if (!is_file($path)) return null;
        $before = libxml_use_internal_errors(true);
        try {
            $raw = file_get_contents($path);
            // Disallow DTDs/entities; do not permit network access during XML parsing.
            if ($raw === false || stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) throw new \RuntimeException('Unsafe XML configuration: ' . $name);
            $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET);
            if ($xml === false) throw new \RuntimeException('Configuration contains invalid XML: ' . $name);
            $data = json_decode(json_encode($xml->children(), JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);
            return $this->cache[$key] = $data;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($before); }
    }
    private function legacyBase(): array
    {
        if (array_key_exists('legacy_base', $this->cache)) return $this->cache['legacy_base'];
        $data = $this->json('webengine');
        // Similar was merged into GlobalMu. Resolve old selections without writing on reads.
        if (is_string($data['website_template'] ?? null) && in_array(strtolower($data['website_template']), ['similar', 'globalmu'], true)) {
            $data['website_template'] = 'GlobalMu';
        }
        // Deployment secrets live in the private file, apart from the shared configuration.
        foreach (self::readSecrets($this->directory) as $key => $value) {
            $data[$key] = $value;
        }
        return $this->cache['legacy_base'] = $data;
    }
    public function legacy(): array
    {
        $data = $this->legacyBase();
        // Secrets may move out of JSON without changing any old service's API.
        foreach (self::ENV_KEYS as $key) {
            $value = getenv('WEBENGINE_' . $key); if ($value !== false) $data[$key] = $value;
        }
        foreach (self::readSecrets($this->directory) as $key => $ignored) {
            if (isset(self::ENV_KEY_SET[$key])) continue;
            $environment = getenv('WEBENGINE_' . $key);
            if ($environment !== false) $data[$key] = $environment;
        }
        return $data;
    }
    public function legacyValue(string $key, $default = null)
    {
        if (isset(self::ENV_KEY_SET[$key]) || array_key_exists($key, self::readSecrets($this->directory))) {
            $environment = getenv('WEBENGINE_' . $key);
            if ($environment !== false) return $environment;
        }
        $base = $this->legacyBase();
        return $base[$key] ?? $default;
    }

    /** Reads the private secret file. A missing or unreadable file means no stored secrets. */
    private static function readSecrets(string $directory): array
    {
        $directory = rtrim($directory, '/\\');
        if (isset(self::$secretCache[$directory])) return self::$secretCache[$directory];
        $secrets = [];
        $path = $directory . '/' . self::SECRET_FILE;
        if (is_file($path) && !is_link($path)) {
            $raw = @file_get_contents($path);
            if ($raw !== false) {
                $data = json_decode($raw, true);
                if (is_array($data)) foreach ($data as $key => $value) {
                    if (is_scalar($value) && preg_match('/^[A-Za-z0-9_]+$/D', (string)$key)) $secrets[(string)$key] = (string)$value;
                }
            }
        }
        return self::$secretCache[$directory] = $secrets;
    }

    /** True when the effective value comes from the environment or the private secret file. */
    public function isExternal(string $key): bool
    {
        if (getenv('WEBENGINE_' . $key) !== false) return true;
        return array_key_exists($key, self::readSecrets($this->directory));
    }

    /** Applies environment variables and the private secret file to a settings array. */
    public static function mergeSecrets(array $settings, string $configDirectory): array
    {
        foreach (self::ENV_KEYS as $key) { $value = getenv('WEBENGINE_' . $key); if ($value !== false) $settings[$key] = $value; }
        foreach (self::readSecrets($configDirectory) as $key => $value) {
            $environment = getenv('WEBENGINE_' . $key);
            if ($environment !== false) { $settings[$key] = $environment; continue; }
            $settings[$key] = $value;
        }        return $settings;
    }
    public function save(string $name, array $data): void { $this->update($name, static function () use ($data): array { return $data; }, []); }
    public function update(string $name, callable $change, ?array $default = null): array
    {
        SafePath::name($name); $path = $this->directory . '/' . $name . '.json';
        $lock = fopen($path . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Could not lock configuration: ' . $name);
        $temporary = null;
        try {
            $this->forget($name); $old = $this->json($name, $default); $new = $change($old);
            if (!is_array($new)) throw new \RuntimeException('Configuration updater must return an array.');
            $json = json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            $temporary = tempnam($this->directory, '.config-');
            if ($temporary === false || file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)) throw new \RuntimeException('Could not write configuration: ' . $name);
            if (is_file($path)) @chmod($temporary, fileperms($path) & 0777);
            // Same-directory rename prevents readers from seeing partial JSON; fallback to copy+unlink on Windows handle contention.
            $replaced = @rename($temporary, $path);
            if (!$replaced) {
                $replaced = @copy($temporary, $path);
                if ($replaced) {
                    @unlink($temporary);
                }
            }
            if (!$replaced) throw new \RuntimeException('Could not replace configuration: ' . $name);
            $temporary = null; $this->cache['json:' . $name] = $new;
            if ($name === 'webengine') unset($this->cache['legacy_base']);
            ++$this->generation;
            return $new;
        } finally {
            if ($temporary !== null && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }
    public static function revisionOf(array $stored): string
    {
        return hash('sha256', json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
    public static function assertRevision(array $stored, string $expected): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $expected) || !hash_equals(self::revisionOf($stored), $expected)) throw new \DomainException('Configuration changed in another session. Reload before saving.');
    }
    public function revision(): string
    {
        $this->forget('webengine');
        return self::revisionOf($this->json('webengine'));
    }
    public function patchLegacy(array $changes, ?string $expectedRevision = null): void
    {
        // Write stored values, never the effective environment credentials.
        foreach(self::ENV_KEYS as $key) if(getenv('WEBENGINE_' . $key) !== false) unset($changes[$key]);
        // Secrets are stored apart from the shared configuration so they never
        // travel with the public settings file.
        $secrets = [];
        foreach (self::SECRET_KEYS as $key) {
            if (!array_key_exists($key, $changes)) continue;
            if (getenv('WEBENGINE_' . $key) !== false) { unset($changes[$key]); continue; }
            $secrets[$key] = (string) $changes[$key];
            unset($changes[$key]);
        }
        if ($changes || $secrets) $this->update('webengine', function (array $stored) use ($changes, $secrets, $expectedRevision): array {
            if ($expectedRevision !== null) self::assertRevision($stored, $expectedRevision);
            if ($secrets) $this->writeSecrets($secrets);
            return array_replace($stored, $changes);
        });
    }

    /** Stores deployment secrets in the private file with the same guarantees as a config write. */
    public function writeSecrets(array $values): void
    {
        $directory = $this->directory . '/private';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new \RuntimeException('Could not create the private configuration directory.');
        $path = $this->directory . '/' . self::SECRET_FILE;
        $lock = fopen($path . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Could not lock the private secret file.');
        $temporary = null;
        try {
            $secrets = self::readSecrets($this->directory);
            foreach ($values as $key => $value) $secrets[(string)$key] = (string)$value;
            $json = json_encode($secrets, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            $temporary = tempnam($directory, '.secret-');
            if ($temporary === false || file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)) throw new \RuntimeException('Could not write the private secret file.');
            if (is_file($path)) @chmod($temporary, fileperms($path) & 0777);
            $replaced = @rename($temporary, $path);
            if (!$replaced) {
                $replaced = @copy($temporary, $path);
                if ($replaced) {
                    @unlink($temporary);
                }
            }
            if (!$replaced) throw new \RuntimeException('Could not replace the private secret file.');
            $temporary = null;
            self::$secretCache[rtrim($this->directory, '/\\')] = $secrets;
            unset($this->cache['legacy_base']);
            ++$this->generation;
        } finally {
            if ($temporary !== null && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }    public function forget(?string $name = null): void
    {
        ++$this->generation;
        if ($name === null) { $this->cache = []; return; }
        foreach (['json:','module:','xml:'] as $prefix) unset($this->cache[$prefix . $name]);
        if ($name === 'webengine') unset($this->cache['legacy_base']);
    }
}

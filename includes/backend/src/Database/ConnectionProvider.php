<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database;
use WebEngine\Backend\Config\Repository;
final class ConnectionProvider
{
    private Repository $config;
    private array $connections = [];
    private bool $shared;
    private $factory;
    /** @var array|null Effective settings captured for an isolated operation. */
    private ?array $snapshotSettings = null;
    public function __construct(Repository $config, bool $shared = false, ?callable $factory = null) { $this->config = $config; $this->shared = $shared; $this->factory = $factory; }
    public function get(string $name): \dB
    {
        if (!in_array($name, ['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'], true)) throw new \InvalidArgumentException('Unknown database connection.');
        $settings = $this->snapshotSettings ?? $this->config->legacy();
        if ($name === 'ZendaWeb' || $name === 'WebEngine') {
            $use3 = !empty($settings['SQL_USE_3_DB']) || !empty($settings['SQL_USE_WEB_DB']);
            $db3 = (string)($settings['SQL_DB_3_NAME'] ?? $settings['SQL_DB_WEB_NAME'] ?? '');
            if ($use3 && $db3 !== '') {
                $logical = 'ZendaWeb';
                $database = $db3;
            } else {
                $logical = !empty($settings['SQL_USE_2_DB']) ? 'Me_MuOnline' : 'MuOnline';
                $database = $settings[$logical === 'Me_MuOnline' ? 'SQL_DB_2_NAME' : 'SQL_DB_NAME'];
            }
        } elseif ($name === 'Me_MuOnline') {
            $logical = !empty($settings['SQL_USE_2_DB']) ? 'Me_MuOnline' : 'MuOnline';
            $database = $settings[$logical === 'Me_MuOnline' ? 'SQL_DB_2_NAME' : 'SQL_DB_NAME'];
        } else {
            $logical = 'MuOnline';
            $database = $settings['SQL_DB_NAME'];
        }
        $key = hash('sha256', json_encode([$logical, $settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $database, $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']]));
        if ($this->shared && isset($this->connections[$key])) return $this->connections[$key];
        $db = $this->factory ? ($this->factory)($logical, $settings) : new \dB($settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $database, $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']);
        if (!$db instanceof \dB || $db->dead) throw new \RuntimeException('Database connection unavailable.');
        $db->setDiagnosticConnection($logical);
        if ($this->shared) $this->connections[$key] = $db;
        return $db;
    }
    /** Qualify a table for same-session cross-database transactions on this SQL Server. */
    public function qualifiedTable(string $connection, string $table, string $schema = 'dbo'): string
    {
        if (!in_array($connection, ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'], true)) throw new \InvalidArgumentException('Unknown database connection.');
        foreach ([$table, $schema] as $identifier) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) throw new \DomainException('Invalid SQL table identifier.');
        }
        $settings = $this->snapshotSettings ?? $this->config->legacy();
        $database = (string)($settings['SQL_DB_NAME'] ?? '');
        if ($connection === 'Me_MuOnline' && !empty($settings['SQL_USE_2_DB'])) $database = (string)($settings['SQL_DB_2_NAME'] ?? '');
        if ($connection === 'ZendaWeb' || $connection === 'WebEngine') {
            if ((!empty($settings['SQL_USE_3_DB']) || !empty($settings['SQL_USE_WEB_DB'])) && (string)($settings['SQL_DB_3_NAME'] ?? $settings['SQL_DB_WEB_NAME'] ?? '') !== '') {
                $database = (string)($settings['SQL_DB_3_NAME'] ?? $settings['SQL_DB_WEB_NAME']);
            } elseif (!empty($settings['SQL_USE_2_DB'])) {
                $database = (string)($settings['SQL_DB_2_NAME'] ?? '');
            }
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,127}$/D', $database)) throw new \DomainException('Invalid or missing SQL database name.');
        return '[' . $database . '].[' . $schema . '].[' . $table . ']';
    }
    /** Identity check only; no settings or credentials leave the provider. */
    public function usesConfiguration(Repository $config): bool { return $this->config === $config; }
    /** In-memory operation binding; never inherits shared connections or persists secrets. */
    public function withSettingsSnapshot(Repository $config, array $settings): self
    {
        if (!$this->usesConfiguration($config)) throw new \DomainException('Connection snapshot requires the same configuration repository.');
        $snapshot = clone $this;
        $snapshot->snapshotSettings = $settings;
        $snapshot->connections = [];
        return $snapshot;
    }
    public function reset(): void { $this->connections = []; }
}

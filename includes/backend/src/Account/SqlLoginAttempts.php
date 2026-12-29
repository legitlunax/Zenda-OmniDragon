<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Existing website IP-lockout persistence, shared by native and legacy channels. */
final class SqlLoginAttempts
{
    private $database;
    private string $table;
    private int $maximum;
    private int $minutes;
    public function __construct($database, string $table, int $maximum, int $minutes)
    {
        if (!is_object($database) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $table)) throw new \InvalidArgumentException('Invalid login attempt storage.');
        if ($maximum < 1 || $minutes < 1) throw new \InvalidArgumentException('Invalid login lockout policy.');
        $this->database=$database; $this->table=$table; $this->maximum=$maximum; $this->minutes=$minutes;
    }
    private function latest(string $ip)
    {
        return $this->database->query_fetch_single('SELECT * FROM '.$this->table.' WHERE ip_address = ? ORDER BY id DESC', [$ip]);
    }
    public function count(string $ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return null;
        $row=$this->latest($ip);
        return is_array($row) ? $row['failed_attempts'] : null;
    }
    public function allowed(string $ip): ?bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return null;
        if ($this->count($ip) < $this->maximum) return true;
        $row=$this->latest($ip);
        if (!is_array($row)) return true;
        if (time() < $row['unlock_timestamp']) return null;
        if (!$this->clear($ip)) throw new \RuntimeException('Could not clear expired login attempts.');
        return true;
    }
    /** The channel must first establish that this is an existing, valid username. */
    public function recordFailure($username, string $ip): bool
    {
        if (!is_scalar($username) || !filter_var($ip, FILTER_VALIDATE_IP)) return false;
        $failed=$this->count($ip);
        $timeout=time()+$this->minutes*60;
        if ($failed >= 1) {
            if ($failed+1 >= $this->maximum) {
                return (bool)$this->database->query('UPDATE '.$this->table.' SET username = ?, ip_address = ?, failed_attempts = failed_attempts + 1, unlock_timestamp = ?, timestamp = ? WHERE ip_address = ?', [$username,$ip,$timeout,time(),$ip]);
            }
            return (bool)$this->database->query('UPDATE '.$this->table.' SET username = ?, ip_address = ?, failed_attempts = failed_attempts + 1, timestamp = ? WHERE ip_address = ?', [$username,$ip,time(),$ip]);
        }
        // Retain the original first-attempt/threshold behavior during migration.
        return (bool)$this->database->query('INSERT INTO '.$this->table.' (username, ip_address, unlock_timestamp, failed_attempts, timestamp) VALUES (?, ?, ?, ?, ?)', [$username,$ip,0,1,time()]);
    }
    public function clear(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        return (bool)$this->database->query('DELETE FROM '.$this->table.' WHERE ip_address = ?', [$ip]);
    }
}

<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Tasks;

/** Fixed schedule persistence on the configured website connection, resolved lazily. */
final class TaskRepository
{
    private $database;
    public function __construct($database) { $this->database = $database; }
    private function table(): string
    {
        if (!defined('ZendaWeb_CRON')) throw new \RuntimeException('Task table mapping is unavailable.');
        $table = constant('ZendaWeb_CRON');
        if (!is_string($table) || !preg_match('/\A(?:[A-Za-z_][A-Za-z0-9_]*|\[[A-Za-z_][A-Za-z0-9_]*\])(?:\.(?:[A-Za-z_][A-Za-z0-9_]*|\[[A-Za-z_][A-Za-z0-9_]*\])){0,2}\z/D', $table)) throw new \DomainException('Invalid task table mapping.');
        return $table;
    }
    private function database()
    {
        if (is_callable($this->database)) $this->database = ($this->database)();
        return $this->database;
    }
    public function all(): array
    {
        $database = $this->database();
        $table = $this->table();
        $rows = $database->query_fetch('SELECT * FROM '.$table.' ORDER BY cron_id ASC');
        if ($rows === false) throw new \RuntimeException('Could not load automatic tasks.');
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }
    public function find(int $id): ?array
    {
        if ($id < 1) throw new \InvalidArgumentException('Invalid task ID.');
        $table = $this->table();
        $row = $this->database()->query_fetch_single('SELECT * FROM '.$table.' WHERE cron_id = ?', [$id]);
        return is_array($row) ? $row : null;
    }
    public function recordCompletion(int $id, int $timestamp): void
    {
        if ($id < 1 || $timestamp < 0) throw new \InvalidArgumentException('Invalid task completion.');
        $table = $this->table();
        if (!$this->database()->query('UPDATE '.$table.' SET cron_last_run = ? WHERE cron_id = ?', [$timestamp, $id])) throw new \RuntimeException('Could not record task completion.');
    }
    private function write(string $sql, array $parameters = []): void
    {
        if (!$this->database()->query($sql, $parameters)) throw new \RuntimeException('Could not save automatic task changes.');
    }
    private function id(int $id): void
    {
        if ($id < 1) throw new \InvalidArgumentException('Invalid task ID.');
    }
    public function findByFile(string $file): ?array
    {
        $table = $this->table();
        // Installed SQL Server catalogs may use TEXT, which cannot compare directly.
        $row = $this->database()->query_fetch_single('SELECT * FROM '.$table.' WHERE CAST(cron_file_run AS VARCHAR(260)) = ?', [$file]);
        return is_array($row) ? $row : null;
    }
    public function insert(string $name, string $file, int $interval, string $checksum): void
    {
        if ($interval < 1) throw new \InvalidArgumentException('Invalid task interval.');
        $this->write('INSERT INTO '.$this->table().' (cron_name, cron_file_run, cron_run_time, cron_status, cron_protected, cron_file_md5) VALUES (?, ?, ?, ?, ?, ?)', [$name,$file,$interval,1,0,$checksum]);
    }
    public function setEnabled(int $id, bool $enabled): void
    {
        $this->id($id);
        $this->write('UPDATE '.$this->table().' SET cron_status = ? WHERE cron_id = ?', [$enabled?1:0,$id]);
    }
    public function setAllEnabled(bool $enabled): void
    {
        // Both statements are fixed; no caller-controlled SQL fragments.
        $this->write($enabled?'UPDATE '.$this->table().' SET cron_status = 1':'UPDATE '.$this->table().' SET cron_status = 0');
    }
    public function resetLastRun(int $id): void
    {
        $this->id($id);
        $this->write('UPDATE '.$this->table().' SET cron_last_run = NULL WHERE cron_id = ?', [$id]);
    }
    public function resetAllLastRuns(): void
    {
        $this->write('UPDATE '.$this->table().' SET cron_last_run = NULL');
    }
    public function delete(int $id): void
    {
        $this->id($id);
        $this->write('DELETE FROM '.$this->table().' WHERE cron_id = ?', [$id]);
    }
    public function setInterval(int $id, int $interval): void
    {
        $this->id($id);
        if ($interval < 1) throw new \InvalidArgumentException('Invalid task interval.');
        $this->write('UPDATE '.$this->table().' SET cron_run_time = ? WHERE cron_id = ?', [$interval,$id]);
    }
}
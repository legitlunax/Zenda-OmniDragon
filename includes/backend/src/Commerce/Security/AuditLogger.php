<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Security;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;

/** Business audit is mandatory and shares its caller's transaction owner. */
final class AuditLogger
{
    private SqlConnectionInterface $connection;
    private string $schema;
    public function __construct(SqlConnectionInterface $connection, string $schema = 'dbo')
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $schema)) throw new \InvalidArgumentException('Invalid Core schema.');
        $this->connection = $connection; $this->schema = $schema;
    }
    public function record(string $actor, string $ip, string $action, string $target, ?array $before = null, ?array $after = null): void
    {
        Audit::record($this->connection,$this->schema,$actor,$ip,$action,$target,$before??[],$after??[]);
    }
}

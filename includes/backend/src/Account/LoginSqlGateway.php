<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Adapt credential/lockout query conventions to existing strict SDK transports; no SQL or codecs here. */
final class LoginSqlGateway
{
    private $factory;
    private $guard;
    private ?SqlConnectionInterface $connection = null;
    public function __construct(callable $factory, callable $guard)
    {
        $this->factory=$factory; $this->guard=$guard;
    }
    private function connection(): SqlConnectionInterface
    {
        ($this->guard)();
        if ($this->connection===null) {
            $connection=($this->factory)();
            if (!$connection instanceof SqlConnectionInterface) throw new \LogicException('Native login requires a strict SQL transport.');
            ($this->guard)();
            $this->connection=$connection;
        }
        return $this->connection;
    }
    public function query_fetch(string $sql, array $arguments=[]): ?array
    {
        return $this->connection()->fetchAll($sql,$arguments) ?: null;
    }
    public function query_fetch_single(string $sql, array $arguments=[]): ?array
    {
        // Legacy latest-row reads select ordered history; strict fetchOne would reject that history.
        return $this->connection()->fetchAll($sql,$arguments)[0] ?? null;
    }
    public function query(string $sql, array $arguments=[]): bool
    {
        $this->connection()->execute($sql,$arguments);
        // A successful statement with zero/unknown affected rows still succeeded.
        return true;
    }
    public function fetchOneOrFail(string $sql, array $arguments=[]): ?array
    {
        return $this->connection()->fetchOne($sql,$arguments);
    }
}

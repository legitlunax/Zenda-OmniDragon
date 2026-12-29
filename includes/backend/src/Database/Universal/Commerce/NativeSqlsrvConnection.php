<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Optional native sqlsrv transport. Injection permits isolated driver contract tests. */
final class NativeSqlsrvConnection implements SqlConnectionInterface
{
    private $connection;
    private array $operations;
    private bool $active = false;

    public function __construct($connection, ?array $operations = null)
    {
        if ($operations === null) {
            if (!extension_loaded('sqlsrv') || !is_resource($connection)) throw new \DomainException('The native MSSQL transport is unavailable.');
            $operations = [
                'prepare'=>'sqlsrv_prepare', 'execute'=>'sqlsrv_execute', 'fetch'=>'sqlsrv_fetch_array',
                'next'=>'sqlsrv_next_result', 'fields'=>'sqlsrv_num_fields', 'affected'=>'sqlsrv_rows_affected',
                'free'=>'sqlsrv_free_stmt', 'begin'=>'sqlsrv_begin_transaction',
                'commit'=>'sqlsrv_commit', 'rollback'=>'sqlsrv_rollback',
            ];
        }
        foreach (['prepare','execute','fetch','next','fields','affected','free','begin','commit','rollback'] as $key) {
            if (!isset($operations[$key]) || !is_callable($operations[$key])) throw new \InvalidArgumentException('Invalid MSSQL transport operations.');
        }
        $this->connection = $connection;
        $this->operations = $operations;
    }
    public function driver(): string { return 'sqlsrv'; }
    public function inTransaction(): bool { return $this->active; }
    private function invoke(string $operation, array $arguments = [])
    {
        try { return ($this->operations[$operation])(...$arguments); }
        catch (\Throwable $error) { throw new \RuntimeException('Commerce database operation failed.'); }
    }
    private function statement(string $sql, array &$params)
    {
        [$sql,$params]=ParameterBindings::normalize($sql,$params);
        foreach ($params as $key=>$value) if (!is_int($key) || (!is_scalar($value) && $value !== null)) throw new \InvalidArgumentException('Invalid MSSQL parameter.');
        // sqlsrv_prepare binds by reference. Keep these variables alive until statement free.
        $bindings = [];
        foreach ($params as &$value) $bindings[] = &$value;
        unset($value);
        $statement = $this->invoke('prepare', [$this->connection, $sql, $bindings]);
        if ($statement === false) throw new \RuntimeException('Commerce database operation failed.');
        try { $executed=$this->invoke('execute', [$statement]); }
        catch(\Throwable $error){$this->invoke('free',[$statement]);throw $error;}
        if ($executed !== true) {
            $this->invoke('free', [$statement]);
            throw new \RuntimeException('Commerce database operation failed.');
        }
        return $statement;
    }
    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->statement($sql, $params);
        try {
            $result = null;
            do {
                $fields = $this->invoke('fields', [$statement]);
                if ($fields === false) throw new \RuntimeException('Commerce database read failed.');
                if ($fields > 0) {
                    $rows = [];
                    while (($row = $this->invoke('fetch', [$statement, defined('SQLSRV_FETCH_ASSOC') ? SQLSRV_FETCH_ASSOC : 2])) !== null) {
                        if (!is_array($row)) throw new \RuntimeException('Commerce database read failed.');
                        $rows[] = $row;
                    }
                    if ($result === null) $result = $rows;
                }
                $next = $this->invoke('next', [$statement]);
                if ($next === false) throw new \RuntimeException('Commerce database read failed.');
            } while ($next === true);
            return $result ?? [];
        } finally { $this->invoke('free', [$statement]); }
    }
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        if (count($rows)>1) throw new \RuntimeException('Commerce database result is ambiguous.');
        return $rows[0] ?? null;
    }
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->statement($sql, $params);
        try {
            $count = $this->invoke('affected', [$statement]);
            if (!is_int($count)) throw new \RuntimeException('Commerce database operation failed.');
            do {
                $fields=$this->invoke('fields',[$statement]);
                if($fields===false)throw new \RuntimeException('Commerce database operation failed.');
                if($fields>0)while(($row=$this->invoke('fetch',[$statement,defined('SQLSRV_FETCH_ASSOC')?SQLSRV_FETCH_ASSOC:2]))!==null)if($row===false)throw new \RuntimeException('Commerce database operation failed.');
                $next=$this->invoke('next',[$statement]);
                if($next===false)throw new \RuntimeException('Commerce database operation failed.');
            }while($next===true);
            return $count;
        } finally { $this->invoke('free', [$statement]); }
    }
    public function transaction(callable $operation)
    {
        if ($this->active) throw new \LogicException('Commerce transactions cannot be nested.');
        $before=$this->fetchOne('SELECT @@TRANCOUNT AS transaction_count');
        if((int)($before['transaction_count']??-1)!==0)throw new \LogicException('Commerce requires an unowned MSSQL session.');
        $this->execute('SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
        if ($this->invoke('begin', [$this->connection]) !== true) throw new \RuntimeException('Could not begin the commerce transaction.');
        $this->active = true;
        try {
            $result = $operation($this);
            $state = $this->fetchOne('SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state');
            if ((int)($state['transaction_count']??0)!==1 || (int)($state['transaction_state']??0)!==1) throw new \RuntimeException('Commerce transaction state changed unexpectedly.');
            if ($this->invoke('commit', [$this->connection]) !== true) throw new \RuntimeException('Could not commit the commerce transaction.');
            return $result;
        } catch (\Throwable $error) {
            $this->invoke('rollback', [$this->connection]);
            throw $error;
        } finally { $this->active = false; }
    }
}

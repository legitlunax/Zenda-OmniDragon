<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException;

/** Uses the caller's existing PDO session; never opens a second connection. */
final class PdoMssqlConnection implements SqlConnectionInterface
{
    private \PDO $pdo;
    private string $driver;

    public function __construct($pdoOrDb)
    {
        $pdo = $pdoOrDb instanceof \PDO ? $pdoOrDb : ($pdoOrDb->db ?? null);
        if (!$pdo instanceof \PDO) throw new \InvalidArgumentException('An existing MSSQL PDO session is required.');
        try { $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME); }
        catch(\Throwable $error){throw new \RuntimeException('The MSSQL session driver is unavailable.');}
        if (!in_array($driver, ['sqlsrv', 'dblib', 'odbc'], true)) throw new \DomainException('Commerce Core requires Microsoft SQL Server.');
        // PDO_ODBC uses native SQLPrepare and has no emulate-prepares attribute.
        if ($driver !== 'odbc') {
            try { $native = $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false); }
            catch (\Throwable $error) { throw new \RuntimeException('Native MSSQL prepared statements are unavailable.'); }
            if ($native !== true) throw new \RuntimeException('Native MSSQL prepared statements are unavailable.');
        }
        $this->pdo = $pdo;
        $this->driver = $driver;
    }

    public function driver(): string { return 'pdo_'.$this->driver; }
    public function inTransaction(): bool
    {
        try{return $this->pdo->inTransaction();}
        catch(\Throwable $error){throw new \RuntimeException('Commerce transaction state is unavailable.');}
    }

    private function statement(string $sql, array $params): \PDOStatement
    {
        $expand = $this->driver === 'odbc' ? [ParameterBindings::class, 'odbcTyped'] : null;
        [$sql,$params]=ParameterBindings::normalize($sql,$params,$expand);
        $statement = null;
        try {
            $statement = $this->pdo->prepare($sql);
            if (!$statement) throw new \RuntimeException();
            foreach ($params as $index => $value) {
                if (!is_int($index) || (!is_scalar($value) && $value !== null)) throw new \InvalidArgumentException();
                $type = is_int($value) ? \PDO::PARAM_INT : (is_bool($value) ? \PDO::PARAM_BOOL : ($value === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR));
                if (!$statement->bindValue($index + 1, $value, $type)) throw new \RuntimeException();
            }
            if (!$statement->execute()) throw new \RuntimeException();
            return $statement;
        } catch (\Throwable $error) {
            $failure=$this->failure($error,$statement);
            if ($statement instanceof \PDOStatement) {
                try{$statement->closeCursor();}catch(\Throwable $ignored){}
            }
            // No driver text, SQL, bindings, identifiers or credentials leave this adapter.
            throw $failure;
        }
    }

    private function failure(\Throwable $error,?\PDOStatement $statement=null):DatabaseOperationException
    {
        if($error instanceof DatabaseOperationException)return $error;
        $info=$error instanceof \PDOException?(array)$error->errorInfo:[];
        if(!$info){
            try{$info=$statement!==null?$statement->errorInfo():$this->pdo->errorInfo();}
            catch(\Throwable $ignored){$info=[];}
        }
        return new DatabaseOperationException((array)$info);
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->statement($sql, $params);
        try {
            $result = null;
            do {
                if ($statement->columnCount() > 0) {
                    $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
                    if (!is_array($rows)) throw new \RuntimeException();
                    if ($result === null) $result = $rows;
                }
            } while ($statement->nextRowset());
            if (!in_array($statement->errorCode(),[null,'00000','02000'],true)) throw new \RuntimeException();
            return $result ?? [];
        } catch (\Throwable $error) { throw $this->failure($error,$statement); }
        finally { $statement->closeCursor(); }
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        if (count($rows) > 1) throw new \RuntimeException('Commerce database result is ambiguous.');
        return $rows[0] ?? null;
    }

    public function execute(string $sql, array $params = []): int
    {
        if ($this->driver === 'odbc' && $params === [] && stripos($sql, 'SET LOCK_TIMEOUT') !== false) {
            try { return $this->pdo->exec($sql) ?: 0; }
            catch (\Throwable $error) { throw new \RuntimeException('Commerce database operation failed.'); }
        }
        $statement = $this->statement($sql, $params);
        try {
            $affected=$statement->rowCount();
            do {
                // Read every result, including later batch errors, before committing DDL/DML.
                if($statement->columnCount()>0&&$statement->fetchAll(\PDO::FETCH_ASSOC)===false)throw new \RuntimeException();
            } while($statement->nextRowset());
            if(!in_array($statement->errorCode(),[null,'00000','02000'],true))throw new \RuntimeException();
            return $affected;
        }
        catch(\Throwable $error){throw $this->failure($error,$statement);}
        finally { $statement->closeCursor(); }
    }

    public function transaction(callable $operation)
    {
        if ($this->inTransaction()) throw new \LogicException('Commerce transactions cannot be nested.');
        $before = $this->fetchOne('SELECT @@TRANCOUNT AS transaction_count');
        if ((int)($before['transaction_count']??-1)!==0) throw new \LogicException('Commerce requires an unowned MSSQL session.');
        $this->execute('SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
        try{$began=$this->pdo->beginTransaction();}
        catch(\Throwable $error){throw $this->failure($error);}
        if (!$began) throw new \RuntimeException('Could not begin the commerce transaction.');
        try {
            if ($this->driver === 'odbc') {
                // ODBC starts the server-side transaction on its first statement.
                // Keep that initialization inside the rollback owner as well.
                try { $this->fetchAll('SELECT TOP 1 schema_id FROM sys.schemas'); }
                catch (\Throwable $error) { throw new \RuntimeException('Could not begin the commerce transaction.'); }
            }
            $result = $operation($this);
            $state = $this->fetchOne('SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state');
            if (!$this->inTransaction() || (int)($state['transaction_count'] ?? 0) !== 1 || (int)($state['transaction_state'] ?? 0) !== 1) throw new \RuntimeException('Commerce transaction state changed unexpectedly.');
            try{$committed=$this->pdo->commit();}
            catch(\Throwable $error){throw new \RuntimeException('Could not commit the commerce transaction.');}
            if (!$committed) throw new \RuntimeException('Could not commit the commerce transaction.');
            return $result;
        } catch (\Throwable $error) {
            if ($this->inTransaction()) {
                try{$rolledBack=$this->pdo->rollBack();}
                catch(\Throwable $rollbackError){throw new \RuntimeException('Could not roll back the commerce transaction.');}
                if(!$rolledBack)throw new \RuntimeException('Could not roll back the commerce transaction.');
            }
            throw $error;
        }
    }
}

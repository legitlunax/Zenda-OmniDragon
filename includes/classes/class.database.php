<?php
/**
 * WebEngine CMS database compatibility facade.
 * Original WebEngine CMS copyright (c) 2013-2020 Lautaro Angelico.
 * Licensed under MIT; see LICENSE. Backend refactor retains the legacy API.
 */
class dB {
    public $db = null;
    public $error = null;
    public $ok = false;
    public $dead = false;
    private $transactionFailed = false;
    private $ownsTransaction = false;
    private $repositoryOperation = null;
    private $diagnosticConnection = null;
    public function __construct($SQLHOST, $SQLPORT, $SQLDB, $SQLUSER, $SQLPWD, $SQLDRIVER, $pdo = null) {
        try {
            if ($pdo !== null) {
                if (!$pdo instanceof PDO) throw new InvalidArgumentException('Expected a PDO connection.');
                $this->db = $pdo;
            } else {
                $driver = (int)$SQLDRIVER;
                if ($driver === 3) $dsn = 'odbc:Driver={SQL Server};Server='.$SQLHOST.';Database='.$SQLDB.';';
                elseif ($driver === 2) $dsn = 'sqlsrv:Server='.$SQLHOST.','.$SQLPORT.';Database='.$SQLDB;
                elseif ($driver === 1) $dsn = 'dblib:host='.$SQLHOST.':'.$SQLPORT.';dbname='.$SQLDB;
                else throw new InvalidArgumentException('Unsupported SQL PDO driver.');
                // Preserve the existing ODBC DSN; pass credentials separately.
                $this->db = new PDO($dsn, $SQLUSER, $SQLPWD);
            }
            // Raw PDO remains public for existing character/payment transactions.
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
            $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->ok = true;
        } catch (Throwable $e) {
            $this->dead = true; $this->ok = false;
            $this->failure($e instanceof PDOException ? $e->errorInfo : null, 'connection');
        }
    }
    public static function fromPdo(PDO $pdo) { return new self('', '', '', '', '', 0, $pdo); }
    /** Trusted repository label for this handle only; restore it without changing request context. */
    public function withOperation($operation, callable $work) {
        $previous = $this->repositoryOperation;
        $this->repositoryOperation = is_string($operation) && preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,79}$/D', $operation) ? $operation : null;
        try { return $work($this); }
        finally { $this->repositoryOperation = $previous; }
    }
    /** Logical alias only: never pass a DSN, server name or caller-supplied value here. */
    public function setDiagnosticConnection($name) {
        $this->diagnosticConnection = in_array($name, array('MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'), true) ? $name : null;
    }
    private function parameters($params) { return is_array($params) ? $params : (($params === '' || $params === null) ? array() : array($params)); }
    private function statement($sql, $params, $typed = false) {
        $this->error = null; $this->ok = false;
        if ($this->dead || !$this->db) { $this->failure(null, 'connection'); return false; }
        $statement = null;
        try {
            $parameters = $this->parameters($params);
            if ($typed) foreach ($parameters as $value) if (!is_scalar($value) && $value !== null) throw new InvalidArgumentException('Database parameters must be scalar.');
            $statement = $this->db->prepare($sql);
            if ($statement === false) { $this->failure($this->db->errorInfo(), 'prepare'); return false; }
            if ($typed) foreach ($parameters as $key => $value) {
                $type = is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : (is_bool($value) ? PDO::PARAM_BOOL : PDO::PARAM_STR));
                $statement->bindValue(is_int($key) ? $key + 1 : (':' . ltrim($key, ':')), $value, $type);
            }
            if (!($typed ? $statement->execute() : $statement->execute($parameters))) {
                $this->failure($statement->errorInfo(), 'execute'); $statement->closeCursor(); return false;
            }
            $this->ok = true; return $statement;
        } catch (PDOException $e) {
            $this->failure($e->errorInfo, 'execute');
            if ($statement instanceof PDOStatement) $statement->closeCursor();
            return false;
        }
    }
    public function query($sql, $array = '') {
        $statement = $this->statement($sql, $array);
        if ($statement === false) return false;
        $statement->closeCursor(); return true;
    }
    public function query_fetch($sql, $array = '') {
        $rows = $this->fetch($sql, $array);
        return $rows === false ? false : ($rows ? $rows : null);
    }
    public function query_fetch_single($sql, $array = '') {
        $row = $this->fetchOne($sql, $array); return $row === false ? null : $row;
    }
    /** Stream rows one at a time via cursor; returning false from $visitor stops early. */
    public function query_each($sql, $array, callable $visitor) {
        $statement = $this->statement($sql, $array);
        if ($statement === false) return false;
        try {
            while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                if ($visitor($row) === false) break;
            }
            $state = $statement->errorCode();
            if ($state !== null && $state !== '00000' && $state !== '02000') {
                $this->failure($statement->errorInfo(), 'fetch');
                return false;
            }
            return true;
        } catch (PDOException $e) {
            $this->failure($e->errorInfo, 'fetch');
            return false;
        } finally {
            $statement->closeCursor();
        }
    }
    private function fetchOne($sql, $array, $typed = false) {
        $statement = $this->statement($sql, $array, $typed);
        if ($statement === false) return false;
        try {
            // Single-row callers must not materialize the rest of the result set.
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                $state = $statement->errorCode();
                if ($state !== null && $state !== '00000' && $state !== '02000') {
                    $this->failure($statement->errorInfo(), 'fetch'); return false;
                }
                return null;
            }
            return $row;
        } catch (PDOException $e) { $this->failure($e->errorInfo, 'fetch'); return false; }
        finally { $statement->closeCursor(); }
    }
    private function fetch($sql, $array, $typed = false) {
        $statement = $this->statement($sql, $array, $typed);
        if ($statement === false) return false;
        try {
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === false) { $this->failure($statement->errorInfo(), 'fetch'); return false; }
            return $rows;
        } catch (PDOException $e) { $this->failure($e->errorInfo, 'fetch'); return false; }
        finally { $statement->closeCursor(); }
    }
    // Strict helpers prevent failed reads from masquerading as empty data.
    public function fetchAllOrFail($sql, array $params = array()) {
        $rows = $this->fetch($sql, $params);
        if ($rows === false) throw new RuntimeException($this->error ?: 'Database read failed.');
        return $rows;
    }
    public function fetchOneOrFail($sql, array $params = array()) {
        $row = $this->fetchOne($sql, $params);
        if ($row === false) throw new RuntimeException($this->error ?: 'Database read failed.');
        return $row;
    }
    public function executeOrFail($sql, array $params = array()) {
        $statement = $this->statement($sql, $params);
        if ($statement === false) throw new RuntimeException($this->error ?: 'Database write failed.');
        try { return $statement->rowCount(); } finally { $statement->closeCursor(); }
    }
    /** Opt-in scalar binding for new repositories; legacy execute-array contracts remain unchanged. */
    public function fetchAllTypedOrFail($sql, array $params = array()) {
        $rows = $this->fetch($sql, $params, true);
        if ($rows === false) throw new RuntimeException($this->error ?: 'Database read failed.');
        return $rows;
    }
    public function fetchOneTypedOrFail($sql, array $params = array()) {
        $row = $this->fetchOne($sql, $params, true);
        if ($row === false) throw new RuntimeException($this->error ?: 'Database read failed.');
        return $row;
    }
    public function executeTypedOrFail($sql, array $params = array()) {
        $statement = $this->statement($sql, $params, true);
        if ($statement === false) throw new RuntimeException($this->error ?: 'Database write failed.');
        try { return $statement->rowCount(); } finally { $statement->closeCursor(); }
    }
    public function transaction(callable $operation) {
        if ($this->dead || !$this->db) throw new RuntimeException('Database connection unavailable.');
        if ($this->db->inTransaction()) throw new LogicException('Nested transactions are not supported; pass the owning transaction to the service.');
        if (!$this->db->beginTransaction()) throw new RuntimeException('Could not start database transaction.');
        $this->ownsTransaction = true; $this->transactionFailed = false;
        try {
            $result = $operation($this);
            if ($this->transactionFailed) throw new RuntimeException('Transaction contains a failed database operation.');
            if (!$this->db->commit()) throw new RuntimeException('Could not commit database transaction.');
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack(); throw $e;
        } finally { $this->ownsTransaction = false; $this->transactionFailed = false; }
    }
    private function failure($info, $operation) {
        $this->ok = false; if ($this->ownsTransaction) $this->transactionFailed = true;
        $state = is_array($info) && isset($info[0]) && preg_match('/^[A-Z0-9]{5}$/D', (string)$info[0]) ? $info[0] : 'unknown';
        $reference = bin2hex(random_bytes(8));
        $this->error = 'Database '.$operation.' failed. Reference: '.$reference;
        // Driver messages may contain credentials or submitted data. Exclude them.
        if (defined('WEBENGINE_DATABASE_ERRORLOG')) {
            try {
                $entry = array('at'=>gmdate('c'),'level'=>'error','reference'=>$reference,'operation'=>$operation,'sqlstate'=>$state,
                    'error_id'=>$operation === 'connection' ? 'DATABASE_CONNECTION_FAILED' : 'DATABASE_QUERY_FAILED');
                if ($this->repositoryOperation !== null) $entry['repository_operation'] = $this->repositoryOperation;
                if ($this->diagnosticConnection !== null) $entry['connection'] = $this->diagnosticConnection;
                // Standalone legacy connections must not load or bootstrap the backend.
                if (class_exists('WebEngine\\Backend\\Support\\RequestContext', false)) {
                    $context = \WebEngine\Backend\Support\RequestContext::current();
                    if ($context !== null) {
                        $entry['request_id'] = $context->id();
                        $entry['module'] = $context->module();
                        // Keep the existing operation field for PDO failure-stage consumers.
                        $entry['context_operation'] = $context->operation();
                    }
                }
                // Logging is best effort: a failed sink must not change query/rollback behavior
                // or recursively enter the shared error handler through a write warning.
                @error_log(json_encode($entry).PHP_EOL, 3, WEBENGINE_DATABASE_ERRORLOG);
            } catch (Throwable $loggingFailure) { /* Preserve the original database failure. */ }
        }
    }
}

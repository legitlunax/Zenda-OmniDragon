<?php
// Retain the scalar/arithmetic behavior of CharacterPanel's private credits helper.
declare(strict_types=0);
namespace WebEngine\Backend\Character;

/** Staged adapter around the exact character-operation PDO and explicit website settings. */
final class LegacyWalletRepository implements WalletRepository
{
    private $pdo;
    private array $web;

    public function __construct($operationPdo, array $web)
    {
        $this->pdo = $operationPdo;
        $this->web = $web;
    }

    public function adjust($configId, $amount, $account, $userid, $name): void
    {
        if (!$amount) return;
        if (!$this->pdo->inTransaction()) throw new \LogicException('Character wallet adjustment requires the caller transaction.');
        $c = $this->one('SELECT * FROM '.$this->accountTable('ZendaWeb_CREDITS_CONFIG').' WHERE config_id=?', array($configId));
        if (!$c) throw new \DomainException('The credit cost/reward configuration is missing. Contact an administrator.');
        $who = array('username'=>$account, 'userid'=>$userid, 'character'=>$name);
        if (!isset($who[$c['config_user_col_id']])) throw new \DomainException('Unsupported credit identifier.');
        $table = ($c['config_database'] === 'MuOnline' ? 'dbo.' : $this->accountTablePrefix()).self::id($c['config_table']);
        $col = self::id($c['config_credits_col']); $id = self::id($c['config_user_col']); $value = $who[$c['config_user_col_id']];
        $row = $this->one('SELECT '.$col.' AS balance FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$id.'=?', array($value));
        if (!$row) throw new \DomainException('Credit balance record is missing. Contact an administrator.');
        $next = (int)$row['balance'] + $amount;
        if ($next < 0 || $next > 2000000000) throw new \DomainException('Insufficient credits or credit balance limit reached.');
        $this->write('UPDATE '.$table.' SET '.$col.'=? WHERE '.$id.'=?', array($next, $value));
    }

    private static function id($value)
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \RuntimeException('Invalid database identifier.');
        return '['.$value.']';
    }
    private function accountTablePrefix()
    {
        return !empty($this->web['SQL_USE_2_DB']) ? self::id($this->web['SQL_DB_2_NAME']).'.dbo.' : 'dbo.';
    }
    private function accountTable($table)
    {
        return $this->accountTablePrefix().self::id($table);
    }
    private function query($sql, $args = array())
    {
        $statement = $this->pdo->prepare($sql);
        if (!$statement) {
            $error = $this->pdo->errorInfo();
            throw new \RuntimeException('Database prepare failed'.(!empty($error[2]) ? ': '.$error[2] : '.'));
        }
        if (!$statement->execute($args)) {
            $error = $statement->errorInfo();
            throw new \RuntimeException('Database operation failed'.(!empty($error[2]) ? ': '.$error[2] : '.'));
        }
        return $statement;
    }
    private function one($sql, $args = array())
    {
        $statement = $this->query($sql, $args);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $statement->closeCursor();
        return $rows[0] ?? null;
    }
    private function write($sql, $args = array())
    {
        $statement = $this->query($sql, $args);
        $statement->closeCursor();
    }
}

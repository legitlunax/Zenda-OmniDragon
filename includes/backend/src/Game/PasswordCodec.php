<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Game-server password formats supported by official WebEngine 1.2.7. */
final class PasswordCodec
{
    private string $mode;
    private string $salt;
    /** @var bool|null Explicit comparison decision; null keeps the legacy capability default. */
    private ?bool $caseSensitive;

    private function __construct(string $mode, string $salt, ?bool $caseSensitive = null)
    {
        $this->mode = $mode;
        $this->salt = $salt;
        $this->caseSensitive = $caseSensitive;
    }

    /**
     * Build from the deployment configuration.
     *
     * An explicit comparison decision replaces the ambient capability default;
     * omitting it keeps the legacy behavior unchanged.
     */
    public static function fromConfig(array $config, ?bool $caseSensitive = null): self
    {
        // Old installations only have SQL_ENABLE_MD5. Do not silently migrate them.
        $configured = $config['SQL_PASSWORD_ENCRYPTION'] ?? null;
        if ($configured === null) {
            $mode = !empty($config['SQL_ENABLE_MD5']) ? 'wzmd5' : 'none';
        } else {
            if (!is_string($configured)) throw new \DomainException('Invalid game password format.');
            $mode = strtolower(trim($configured));
        }
        if (!in_array($mode, ['none', 'wzmd5', 'phpmd5', 'sha256'], true)) {
            throw new \DomainException('Invalid game password format.');
        }
        $salt = $config['SQL_SHA256_SALT'] ?? '';
        if (!is_string($salt) && !is_int($salt)) throw new \DomainException('Invalid game password salt.');
        $salt = (string)$salt;
        if (strlen($salt) > 1024 || strpos($salt, "\0") !== false) throw new \DomainException('Invalid game password salt.');
        if ($mode === 'sha256' && $salt === '') throw new \DomainException('Configure the game server SHA256 salt before using this password format.');
        return new self($mode, $salt, $caseSensitive);
    }

    /**
     * Build from the activated draft's declared codec behavior.
     *
     * The draft records the reviewed password mode and comparison semantics. It
     * never carries the salt: that stays deployment secret material. A declared
     * mode that contradicts the deployment is rejected instead of silently
     * changing how stored credentials are compared.
     */
    public static function fromDraft(array $contract, array $config): self
    {
        $declared = AutoDraftRuntime::codecContract($contract);
        $codec = self::fromConfig($config, $declared['declared'] ? $declared['case_sensitive'] : null);
        if ($declared['declared'] && $declared['mode'] !== $codec->mode()) {
            throw new \DomainException('The activated draft password codec does not match the deployment.');
        }
        return $codec;
    }

    public function mode(): string { return $this->mode; }

    /** Explicit comparison policy, or null when no policy was captured. No secret material. */
    public function comparisonCaseSensitive(): ?bool { return $this->caseSensitive; }

    /** Match the native server's byte comparison without changing stored credentials. */
    public function sqlComparison(string $column,string $password,string $username,?bool $caseSensitive=null):array
    {
        if(!preg_match('/^\[?[A-Za-z_][A-Za-z0-9_]*\]?$/D',$column))throw new \DomainException('Invalid password column.');
        $encoded=$this->sqlValue($password,$username);
        if(!($caseSensitive??$this->caseSensitive??Features::supports('case_sensitive_password',false)))return ['sql'=>$column.' = '.$encoded['sql'],'params'=>$encoded['params']];
        $expression=$encoded['sql']==='?'?'CAST(? AS varchar(8000))':$encoded['sql'];
        return ['sql'=>'CONVERT(varbinary(max),'.$column.') = CONVERT(varbinary(max),'.$expression.')','params'=>$encoded['params']];
    }

    /** Schema check for adapter activation or connection configuration validation. */
    public function assertStorage(array $column, int $maximumPasswordLength = 10): void
    {
        $type = strtolower((string)($column['DATA_TYPE'] ?? ''));
        $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
        if (!is_numeric($length)) throw new \DomainException('The game password column could not be verified.');
        $length = (int)$length;
        if (in_array($this->mode, ['wzmd5', 'sha256'], true)) {
            $bytes = $this->mode === 'wzmd5' ? 16 : 32;
            if (!in_array($type, ['binary', 'varbinary'], true) || ($type === 'binary' && $length !== $bytes) || ($type === 'varbinary' && $length !== -1 && $length < $bytes)) {
                throw new \DomainException('The game password column does not match the selected binary password format.');
            }
        } else {
            $characters = $this->mode === 'phpmd5' ? 32 : $maximumPasswordLength;
            if (!in_array($type, ['char', 'varchar', 'nchar', 'nvarchar'], true) || ($length !== -1 && $length < $characters)) {
                throw new \DomainException('The game password column is too short or incompatible with the selected password format.');
            }
        }
    }

    /** SQL expression and positional values; never interpolate credentials into SQL. */
    public function sqlValue(string $password, string $username): array
    {
        if ($this->mode === 'wzmd5') return ['sql' => '[dbo].[fn_md5](?, ?)', 'params' => [$password, $username]];
        if ($this->mode === 'phpmd5') return ['sql' => '?', 'params' => [md5($password)]];
        if ($this->mode === 'sha256') {
            // Hash the same bytes on login and every write, matching upstream's write format.
            // Split into two 32-byte chunks so legacy ODBC drivers with 32-byte binary parameter
            // limits never truncate the 64-hex string.
            $hex = hash('sha256', $password . $username . $this->salt);
            return [
                'sql' => 'CONVERT(binary(32), CAST(? AS varchar(32)) + CAST(? AS varchar(32)), 2)',
                'params' => [substr($hex, 0, 32), substr($hex, 32)]
            ];
        }
        return ['sql' => '?', 'params' => [$password]];
    }
}

<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

/** Numeric transport diagnostics only; never retain driver messages or bindings. */
final class DatabaseOperationException extends \RuntimeException
{
    private ?string $sqlState;
    private ?int $nativeCode;

    public function __construct(array $info = [])
    {
        $state=$info[0]??null;
        $code=$info[1]??null;
        $this->sqlState=is_string($state)&&preg_match('/^[A-Z0-9]{5}$/D',$state)&&!in_array($state,['00000','01000','02000'],true)?$state:null;
        $this->nativeCode=(is_int($code)||is_string($code))&&preg_match('/^-?[0-9]{1,10}$/D',(string)$code)?(int)$code:null;
        parent::__construct('Commerce database operation failed.'.$this->diagnostic());
    }

    public function diagnostic():string
    {
        return ($this->sqlState!==null?' SQLSTATE '.$this->sqlState.'.':'').($this->nativeCode!==null?' Database code '.$this->nativeCode.'.':'');
    }

    public function guidance():string
    {
        if($this->sqlState==='22001')return 'String or binary data was truncated. Compare the affected field sizes with the reviewed Commerce Core schema and check the database driver parameter bindings; native code 0 does not identify a specific column.';
        switch($this->nativeCode){
            case 8152:case 2628:return 'A value exceeds a database column size. Check the Commerce Core schema against the reviewed migrations.';
            case 207:case 208:return 'A required database table or column is missing. Review Commerce Core setup and migrations.';
            case 229:return 'The database login lacks permission for this operation. Review its Commerce Core table permissions.';
            case 2601:case 2627:return 'A unique recipe or audit value conflicts with existing data. Review the managed recipe codes.';
            case 547:return 'A database constraint rejected the profile. Check the Commerce Core schema against the reviewed migrations.';
            case 1205:case 1222:return 'The database was busy or a lock timed out. Retry after other Commerce Core operations finish.';
        }
        return 'Review Commerce Core setup, database permissions and the database driver using these diagnostic codes.';
    }
}
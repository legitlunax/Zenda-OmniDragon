<?php
declare(strict_types=1);
use WebEngine\Backend\Account\LoginRepository;
use WebEngine\Backend\Account\SqlLoginAttempts;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Native\Application;
use WebEngine\Backend\Support\Logger;

return static function (callable $check, callable $throws): void {
    $private=sys_get_temp_dir().'/omni-native-state-'.bin2hex(random_bytes(8));
    mkdir($private,0700);
    try {
        $accounts=new class implements LoginRepository {
            public function usernameColumn(): string { throw new LogicException('Unexpected account access.'); }
            public function userExists($name) { throw new LogicException('Unexpected account access.'); }
            public function validateUser($name,$password) { throw new LogicException('Unexpected account access.'); }
            public function retrieveUserID($name) { throw new LogicException('Unexpected account access.'); }
            public function accountInformation($id) { throw new LogicException('Unexpected account access.'); }
        };
        $database=new class {
            public function query_fetch_single($sql,$args) { throw new LogicException('Unexpected attempt query.'); }
            public function query($sql,$args) { throw new LogicException('Unexpected attempt write.'); }
        };
        $config=new Repository($private.'/no-config');
        $attempts=new SqlLoginAttempts($database,'Attempts',5,15);
        $logger=new Logger($private.'/audit.log');
        $downloads=static function () { throw new LogicException('Unexpected download resolution.'); };
        $app=new Application($config,$accounts,$attempts,$private,$logger,$downloads);
        $check($app instanceof Application && scandir($private)===['.','..'],'Native composition is cold: no account/attempt queries, settings or session writes.');
        $public=dirname(__DIR__,3).'/native/public';
        foreach ([$private.'/missing',$public,$public.'/assets'] as $unsafe) {
            $throws(static function () use ($config,$accounts,$attempts,$unsafe,$logger,$downloads): void {
                new Application($config,$accounts,$attempts,$unsafe,$logger,$downloads);
            },'Missing or public runtime storage refuses native construction.',InvalidArgumentException::class);
        }
        // The actual production loader is isolated from the unit runner's legacy loader.
        $script=<<<'PHP'
require $argv[1];
$denied=false;
try { class_exists('WebEngine\Backend\Kernel'); } catch (LogicException $e) { $denied=true; }
$driverDenied=false;
try { new WebEngine\Backend\Database\Universal\Commerce\PdoMssqlConnection(new PDO('sqlite::memory:')); }
catch (DomainException $e) { $driverDenied=true; }
$exception=new ZendaMod\CommerceCore\Persistence\DatabaseOperationException(['22001',0,'private-driver-text']);
$safe=$exception instanceof WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException
    && strpos($exception->getMessage(),'private-driver-text')===false;
echo json_encode([$denied,class_exists('Connection',false),function_exists('backend'),$driverDenied,
    ZendaMod\CommerceCore\Domain\Items\ItemCodecCatalog::width('muemu-16'),$safe]);
PHP;
        $process=proc_open([PHP_BINARY,'-r',$script,dirname(__DIR__,3).'/native/bootstrap.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start native loader check.');
        fclose($pipes[0]); $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
        $result=json_decode($output,true);
        $check($status===0 && $errors==='' && is_array($result) && array_slice($result,0,3)===[true,false,false],'Native loader denies undeclared host dependencies and loads no legacy helpers.');
        $check(array_slice($result,3)===[true,16,true],'Native package loads canonical SDK dependencies and preserves unsupported-driver/secret-redaction boundaries.');
    } finally { rmdir($private); }
};

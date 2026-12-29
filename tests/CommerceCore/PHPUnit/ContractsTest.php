<?php
declare(strict_types=1);
namespace ZendaMod\CommerceCore\Tests;

/** Optional PHPUnit facade over the same dependency-free contract suites. */
final class ContractsTest extends \PHPUnit\Framework\TestCase
{
    public function testIsolatedContracts():void
    {
        $check=static function(bool $condition,string $label):void{self::assertTrue($condition,$label);};
        $throws=static function(callable $work,string $label,string $type=\Throwable::class):void{
            try{$work();}catch(\Throwable $error){self::assertInstanceOf($type,$error,$label);return;}
            self::fail($label.' (expected rejection)');
        };
        foreach(glob(dirname(__DIR__).'/Unit/*Test.php') as $path){$suite=require $path;$suite($check,$throws);}
    }
}

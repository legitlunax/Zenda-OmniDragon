<?php
declare(strict_types=1);
namespace WebEngine\Backend\Lottery;

/** All lottery persistence and reward writes share this transaction owner. */
interface Repository
{
    public function installed():bool;
    public function transaction(callable $operation);
    public function now():int;
    public function find(int $id,bool $lock=false):?array;
    public function save(?int $id,array $data):int;
    public function available():array;
    public function due(int $limit):array;
    public function entries(int $id):array;
    public function participation(int $id,string $account):array;
    public function enter(int $id,string $account,?string $character):void;
    public function awards(string $account):array;
    public function award(int $id,string $account,bool $lock=false):?array;
    public function addAward(array $data):void;
    public function claim(int $id,?string $character,int $now):void;
    public function audit(int $id,string $actor,string $event,array $details=[]):void;
    public function catalog(int $page):array;
    public function history(int $id,int $page):array;
    public function message(int $id,string $message):void;
}

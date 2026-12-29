<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Native game state is read-only. Website evidence, awards and claims share one transaction owner. */
interface Repository
{
    public function transaction(callable $operation);
    public function support():array;
    public function snapshot(int $group,bool $includeRoster=false):array;
    public function guildForCharacter(string $username,string $character,bool $lock=false):?array;
    public function cycle(string $key,bool $lock=false):?array;
    public function saveCycle(array $cycle):array;
    public function createAwards(int $cycleId,array $awards):void;
    public function awardsFor(int $userId):array;
    public function award(int $id,bool $lock=false):?array;
    public function markClaimed(int $id,int $userId,int $time):void;
    public function history(int $limit=50,int $offset=0,?int $group=null,bool $verifiedOnly=false):array;
    public function historyCount(int $group,bool $verifiedOnly=true):int;
    public function statistics(int $group):array;
    public function registrations(int $group,int $limit=100,int $offset=0):array;
    public function registrationsCount(int $group):int;
    public function registrationForCycle(string $key,int $guildId,bool $lock=false):?array;
    public function createRegistration(array $row):array;
    public function registration(int $id,bool $lock=false):?array;
    public function saveRegistration(array $row):void;
    public function audit(string $actor,string $action,array $context):void;
    public function logs(int $limit=100,int $offset=0):array;
    public function logsCount():int;
}

<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\ReadService;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Kernel;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/sdk-read-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700, true);
    try {
        $config = new Repository($directory);
        $config->save('webengine', ['SQL_DB_HOST'=>'fixture', 'SQL_DB_PORT'=>1433,
            'SQL_DB_NAME'=>'GameFixture', 'SQL_DB_2_NAME'=>'AccountFixture', 'SQL_USE_2_DB'=>true,
            'SQL_DB_USER'=>'', 'SQL_DB_PASS'=>'', 'SQL_PDO_DRIVER'=>3]);
        $db = dB::fromPdo(new PDO('sqlite::memory:'));
        $db->executeOrFail('CREATE TABLE Players (Hero TEXT, Owner TEXT, Job INTEGER, ExperienceLevel INTEGER, Rebirth INTEGER)');
        $db->executeOrFail("INSERT INTO Players VALUES ('Alpha','owner',16,120,3),('Beta','owner',0,90,2),('Secret','other',32,400,20)");
        $db->executeOrFail('CREATE TABLE Sessions (Connected INTEGER)');
        $db->executeOrFail('INSERT INTO Sessions VALUES (1),(0),(1)');
        $aliases = [];
        $provider = new ConnectionProvider($config, false, static function($name, $settings) use ($db, &$aliases): dB {
            $aliases[] = $name;
            return $db;
        });
        $column = static function(string $name): array { return ['status'=>'matched', 'column'=>$name]; };
        $mapping = ['domains'=>[
            'character'=>['status'=>'matched', 'connection'=>'MuOnline', 'table'=>'Players', 'columns'=>[
                'name'=>$column('Hero'), 'account_id'=>$column('Owner'), 'class'=>$column('Job'),
                'level'=>$column('ExperienceLevel'), 'resets'=>$column('Rebirth')]],
            'online_status'=>['status'=>'matched', 'connection'=>'Me_MuOnline', 'table'=>'Sessions',
                'columns'=>['connect_stat'=>$column('Connected')]],
        ]];
        $caps = new CapabilityRegistry(['flags'=>['resets'=>true]]);
        $sdk = new UniversalDataAccess($provider, $mapping, $caps);
        $service = new ReadService($provider, $sdk);
        $check($service->online() === 2, 'Production read service uses renamed SDK online-status mappings.');
        $expected = [['name'=>'Alpha','class'=>16,'level'=>120,'resets'=>3], ['name'=>'Beta','class'=>0,'level'=>90,'resets'=>2]];
        $check($service->characters('owner') === $expected, 'Renamed SDK account character reads retain the exact four-field public shape and numeric types.');
        $check(in_array('MuOnline', $aliases, true) && in_array('Me_MuOnline', $aliases, true), 'SDK resolves character and account-status logical database aliases independently.');
        $check($service->characters("owner' OR 1=1 --") === [], 'SDK account ownership remains parameterized.');
        $check($service->characters('missing') === [], 'Missing account returns no characters, not another account roster.');
        $throws(static function() use ($sdk): void { $sdk->getAccountCharacterSummaries(' '); }, 'Empty summary account is rejected.', InvalidArgumentException::class);
        $missingReset = $mapping;
        unset($missingReset['domains']['character']['columns']['resets']);
        $withoutReset = new ReadService($provider, new UniversalDataAccess($provider, $missingReset, $caps));
        $rows = $withoutReset->characters('owner');
        $check(count($rows) === 2 && $rows[0]['resets'] === 0, 'Absent optional resets use zero without consulting unrelated legacy reset constants.');
        $disabled = new ReadService($provider, new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(['flags'=>['resets'=>false]])));
        $check($disabled->characters('owner')[0]['resets'] === 0, 'Disabled reset capability is respected even when the column exists.');
        foreach (['account_id','name','class','level'] as $role) {
            $bad = $mapping;
            unset($bad['domains']['character']['columns'][$role]);
            $unsafe = new ReadService($provider, new UniversalDataAccess($provider, $bad, $caps));
            try { $unsafe->characters('owner'); throw new LogicException('Missing mapping was accepted.'); }
            catch (Exception $error) { $check($error->status === 503 && $error->getPrevious() instanceof DomainException, 'Incomplete discovered '.$role.' mapping fails closed behind the existing API error contract.'); }
        }
        $bad = $mapping;
        $bad['domains']['online_status']['status'] = 'ambiguous';
        $unsafe = new ReadService($provider, new UniversalDataAccess($provider, $bad, $caps));
        try { $unsafe->online(); throw new LogicException('Ambiguous online mapping was accepted.'); }
        catch (Exception $error) { $check($error->status === 503, 'Ambiguous online mapping is unavailable, never a fabricated zero.'); }
        $bad = $mapping;
        $bad['domains']['character']['table'] = 'Players; DROP TABLE Players';
        $unsafe = new ReadService($provider, new UniversalDataAccess($provider, $bad, $caps));
        $throws(static function() use ($unsafe): void { $unsafe->characters('owner'); }, 'Unsafe mapped identifiers are rejected.', Exception::class);
        $kernel = new Kernel($directory, $config);
        $kernel->services()->replace('connections', static function() use ($provider): ConnectionProvider { return $provider; });
        $kernel->services()->replace('universal.db', static function() use ($sdk): UniversalDataAccess { return $sdk; });
        $production = $kernel->services()->get('game');
        $check($production->online() === 2 && $production->characters('owner') === $expected, 'Actual kernel game registration injects the manager SDK rather than constructing a parallel SQL reader.');
        $db->executeOrFail('DROP TABLE Sessions');
        try { $production->online(); throw new LogicException('Driver failure was hidden.'); }
        catch (Exception $error) { $check($error->status === 503 && $error->getPrevious() !== null, 'Driver failure preserves a generic public 503 and the diagnostic cause.'); }
    } finally {
        foreach (new DirectoryIterator($directory) as $file) if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        rmdir($directory);
    }
};
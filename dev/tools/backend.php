<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$kernel = require dirname(__DIR__, 2) . '/includes/backend/bootstrap.php';
$command = $argv[1] ?? 'help';
try {
    if($command === 'doctor') {
        $legacy = $kernel->config()->legacy(); $settings = $kernel->settings();
        echo 'PHP: '.PHP_VERSION.PHP_EOL;
        echo 'PDO drivers: '.implode(', ',PDO::getAvailableDrivers()).PHP_EOL;
        echo 'Configured SQL driver: '.($legacy['SQL_PDO_DRIVER'] ?? 'missing').PHP_EOL;
        echo 'Game profile: '.($legacy['server_files'] ?? 'missing').PHP_EOL;
        echo 'Template: '.($legacy['website_template'] ?? 'missing').PHP_EOL;
        echo 'API: '.($settings['api']['enabled']?'enabled':'disabled').PHP_EOL;
        echo 'Connection sharing: '.($settings['database']['shared_connections']?'enabled':'disabled (legacy isolation)').PHP_EOL;
        $unreadable=[];
        foreach(glob($kernel->root().'/includes/config/*.json') as $file) { try { $kernel->config()->json(basename($file,'.json')); } catch(Throwable $e) { $unreadable[]=basename($file); } }
        if($unreadable) throw new RuntimeException('Invalid configuration: '.implode(', ',$unreadable));
        echo 'JSON configuration: valid'.PHP_EOL;
        if(in_array('--database',$argv,true)) {
            foreach(['MuOnline','Me_MuOnline'] as $name) {
                $row=$kernel->connections()->get($name)->fetchOneOrFail('SELECT 1 AS connection_ok');
                if((int)($row['connection_ok'] ?? 0)!==1) throw new RuntimeException('Read-only database probe failed.');
                echo $name.': SELECT 1 passed'.PHP_EOL;
            }
        }
    } elseif($command === 'routes') {
        $kernel->bootApi(); foreach($kernel->router()->describe() as $r) echo str_pad($r['method'],7).str_pad('/api/v1'.$r['path'],44).$r['access'].PHP_EOL;
    } elseif($command === 'modules') {
        foreach($kernel->modules()->all() as $m) echo $m['id'].' '.($m['enabled']?'enabled':'disabled').' v'.$m['version'].PHP_EOL;
    } elseif($command === 'validate') {
        $kernel->settings(); $kernel->bootApi();
        $kernel->services()->get('discord.settings');
        foreach(glob($kernel->root().'/includes/config/*.json') as $file) $kernel->config()->json(basename($file,'.json'));
        foreach(glob($kernel->root().'/includes/config/modules/*.xml') as $file) $kernel->config()->xml(basename($file,'.xml'));
        echo 'Backend configuration, dependency graph, routes and module XML are valid.'.PHP_EOL;
    } elseif($command === 'prune-rate-limits') {
        if(!in_array('--offline',$argv,true)) throw new RuntimeException('Stop API traffic and pass --offline before pruning rate-limit files.');
        // Run from Task Scheduler/cron; only files in this dedicated cache directory.
        $count=0; foreach(glob($kernel->root().'/includes/cache/backend-rate-limits/*.json') as $file) {
            $h=fopen($file,'r+'); if(!$h) continue;
            if(flock($h,LOCK_EX|LOCK_NB)) {
                $state=json_decode(stream_get_contents($h),true); $old=is_array($state) && (int)($state['start']??time())<time()-86400;
                flock($h,LOCK_UN); fclose($h);
                if($old && unlink($file)) $count++;
            } else fclose($h);
        }
        echo 'Removed '.$count.' old rate-limit buckets. Run only while API traffic is stopped.'.PHP_EOL;
    } else echo 'Commands: doctor [--database], validate, routes, modules, prune-rate-limits'.PHP_EOL;
} catch(Throwable $e) {
    $reference=bin2hex(random_bytes(8)); try{$kernel->logger()->error($reference,$e);}catch(Throwable $ignored){}
    // Error messages produced by configuration/validation are safe; database messages are sanitized by dB.
    fwrite(STDERR,'Command failed: '.$e->getMessage().' Reference: '.$reference.PHP_EOL);exit(1);
}

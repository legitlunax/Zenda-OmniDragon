<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Admin\ComponentReadiness;
use ZendaMod\CommerceCore\Admin\Workspace;

/** No bootstrap, SQL, HTTP or installed configuration is needed by the model. */
return static function (callable $check, callable $throws): void {
    $settings = ['enabled'=>true, 'subsystems'=>['storage'=>true, 'economy'=>true, 'recipes'=>true]];
    $components = ComponentReadiness::components();
    $validation = ['compatible'=>true, 'subsystems'=>[], 'serial'=>['allocation_allowed'=>true],
        'diagnostics'=>['ok'=>true, 'read_only'=>false, 'checks'=>[['code'=>'fixture', 'ok'=>true]]]];
    foreach ($settings['subsystems'] as $name => $enabled) $validation['subsystems'][$name] = ['compatible'=>true];
    $migrations = [['status'=>'APPLIED']];
    $evidence = array_fill_keys(array_keys($components), ['verified'=>true, 'catalog'=>true]);
    $run = static function (array $s, array $v, array $e, ?array $m = null) use ($migrations): array {
        return ComponentReadiness::overview($s, $v, $m ?? $migrations, $e);
    };
    $ready = $run($settings, $validation, $evidence);
    $check(count($ready) === 7, 'All seven registered modules are represented.');
    $check(array_keys($ready) === ['webshop','market','workshop','store','rewards','lottery','gifts'], 'The report covers the features Commerce Core administers.');
    $check(array_slice(array_keys($components), 3) === array_keys(Workspace::FEATURE_EDITORS), 'The feature editors are the source of the reported components.');
    foreach ($ready as $row) $check($row['state'] === 'ready' && $row['status'] === 'Configuration ready', 'Complete positive evidence reports configuration readiness only.');
    $nativeOff = $evidence; $nativeOff['market']['active'] = false;
    $check($run($settings, $validation, $nativeOff)['market']['state'] === 'disabled', 'An explicit native disablement takes precedence.');
    $nativeOff = $evidence; $nativeOff['gifts']['enabled'] = false;
    $check($run($settings, $validation, $nativeOff)['gifts']['state'] === 'disabled', 'Native feature disablement is retained.');
    $noCore = $settings; $noCore['enabled'] = false;
    $rows = $run($noCore, $validation, $evidence);
    $check($rows['market']['state'] === 'blocked' && $rows['lottery']['state'] === 'ready', 'Core activation blocks item modules, not independent native features.');
    foreach (['storage', 'economy', 'recipes'] as $name) {
        $off = $settings; $off['subsystems'][$name] = false;
        $check($run($off, $validation, $evidence)['workshop']['state'] === 'blocked', 'Workshop requires each declared subsystem.');
    }
    $bad = $validation; $bad['subsystems']['storage']['compatible'] = false;
    $check($run($settings, $bad, $evidence)['webshop']['state'] === 'blocked', 'Incompatible storage blocks Webshop.');
    $bad = $validation; $bad['diagnostics']['read_only'] = true;
    $check($run($settings, $bad, $evidence)['market']['state'] === 'blocked', 'Shared read-only diagnostics block item writes.');
    $check($run($settings, [], $evidence)['workshop']['state'] === 'not_verified', 'Missing diagnostics never report ready.');
    $bad = $validation; unset($bad['diagnostics']['read_only']);
    $check($run($settings, $bad, $evidence)['webshop']['state'] === 'not_verified', 'Partial diagnostic results never report ready.');
    $bad = $validation; $bad['diagnostics']['checks'] = [];
    $check($run($settings, $bad, $evidence)['market']['state'] === 'not_verified', 'Empty diagnostic checks never report ready.');
    $bad['diagnostics']['checks'] = [['ok'=>false]];
    $check($run($settings, $bad, $evidence)['market']['state'] === 'blocked', 'A failed check cannot be overridden by an aggregate success flag.');
    $bad['diagnostics']['checks'] = [[]];
    $check($run($settings, $bad, $evidence)['market']['state'] === 'not_verified', 'Incomplete checks cannot imply success.');
    $check($run($settings, $validation, $evidence, [['status'=>'PENDING']])['market']['state'] === 'blocked', 'Pending migrations are blocking.');
    $check(ComponentReadiness::overview($settings, $validation, null, $evidence)['market']['state'] === 'not_verified', 'Failed migration reads remain unknown.');
    $bad = $validation; $bad['serial']['allocation_allowed'] = false;
    $rows = $run($settings, $bad, $evidence);
    $check($rows['webshop']['state'] === 'blocked' && $rows['workshop']['state'] === 'blocked' && $rows['market']['state'] === 'ready', 'Serial allocation applies to item creation, not escrow transfers.');
    $missing = $evidence; $missing['lottery']['installed'] = false;
    $check($run($settings, $validation, $missing)['lottery']['state'] === 'blocked', 'Missing native feature tables are blocking.');
    $missing['lottery'] = ['available'=>false, 'detail'=>'PRIVATE SQL DRIVER <script>'];
    $rows = $run($settings, $validation, $missing);
    $check($rows['lottery']['state'] === 'not_verified' && strpos(json_encode($rows), 'PRIVATE SQL') === false, 'Failed native probes do not disclose exceptions.');
    $missing = $evidence; $missing['market']['priceable'] = false;
    $check($run($settings, $validation, $missing)['market']['state'] === 'blocked', 'A market without pricing currency is blocked.');
    $missing = $evidence; $missing['workshop']['catalog'] = false;
    $check($run($settings, $validation, $missing)['workshop']['state'] === 'blocked', 'An inactive catalog blocks storage consumers.');
    $unknown = ComponentReadiness::overview([], [], null, []);
    foreach ($unknown as $row) $check($row['state'] === 'not_verified', 'Absent evidence remains unknown for every module.');
};
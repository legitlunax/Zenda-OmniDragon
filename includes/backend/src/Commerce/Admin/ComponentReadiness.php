<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;

/** Pure projection of read-only evidence; never authorizes a runtime operation. */
final class ComponentReadiness
{
    private const DEPENDENCIES = [
        'webshop'=>['storage', 'economy'], 'market'=>['storage', 'economy'],
        'workshop'=>['storage', 'economy', 'recipes'],
    ];

    /** The operator-facing name of each AdminCP feature editor component. */
    private const EDITOR_NAMES = ['store'=>'VIP Store', 'rewards'=>'Community Rewards', 'lottery'=>'Lottery', 'gifts'=>'Gift codes'];

    /**
     * The features this report covers.
     *
     * Commerce Core administers three features itself and four through the
     * AdminCP feature editors, so the report names the features it reads
     * instead of a shared list of switches. The list carries no on/off
     * meaning: every feature answers "am I on?" with its own configuration.
     *
     * @return array<string,string>
     */
    public static function components(): array
    {
        $components = ['webshop'=>'Webshop', 'market'=>'Player Market', 'workshop'=>'Workshop'];
        foreach (array_keys(Workspace::FEATURE_EDITORS) as $key) $components[$key] = self::EDITOR_NAMES[$key] ?? $key;
        return $components;
    }

    /** Missing, failed or incomplete probes are deliberately not successful checks. */
    public static function overview(array $settings, array $validation, ?array $migrations, array $evidence): array
    {
        $rows = [];
        foreach (self::components() as $key => $label) {
            $blocked = []; $unknown = []; $disabled = [];
            $native = $evidence[$key] ?? [];
            foreach (['active', 'enabled'] as $flag) {
                if (array_key_exists($flag, $native) && $native[$flag] === false) $disabled[] = 'The native feature setting is off.';
            }
            if (($native['installed'] ?? null) === false) $blocked[] = 'Required feature tables are not installed.';
            if (($native['available'] ?? null) === false) $unknown[] = 'The native feature checks could not be completed.';
            if (($native['verified'] ?? null) !== true) $unknown[] = 'Native configuration or installation checks are incomplete.';

            if (isset(self::DEPENDENCIES[$key])) {
                if (($settings['enabled'] ?? null) === false) $blocked[] = 'Commerce Core is disabled.';
                elseif (($settings['enabled'] ?? null) !== true) $unknown[] = 'The Core activation setting is unavailable.';
                foreach (self::DEPENDENCIES[$key] as $dependency) {
                    if (($settings['subsystems'][$dependency] ?? null) === false) $blocked[] = ucfirst($dependency).' is disabled.';
                    elseif (($settings['subsystems'][$dependency] ?? null) !== true) $unknown[] = ucfirst($dependency).' activation is not verified.';
                    $compatible = $validation['subsystems'][$dependency]['compatible'] ?? null;
                    if ($compatible === false) $blocked[] = ucfirst($dependency).' mappings are incompatible.';
                    elseif ($compatible !== true) $unknown[] = ucfirst($dependency).' compatibility is not verified.';
                }
                $diagnostics = $validation['diagnostics'] ?? [];
                if (($validation['compatible'] ?? null) === false || ($diagnostics['read_only'] ?? null) === true || ($diagnostics['ok'] ?? null) === false) {
                    $blocked[] = 'Shared compatibility diagnostics restrict item and balance writes.';
                } elseif (($validation['compatible'] ?? null) !== true || ($diagnostics['ok'] ?? null) !== true || ($diagnostics['read_only'] ?? null) !== false || empty($diagnostics['checks'])) {
                    $unknown[] = 'Shared write-readiness diagnostics are incomplete.';
                }
                foreach ($diagnostics['checks'] ?? [] as $check) {
                    if (($check['ok'] ?? null) === false) $blocked[] = 'A shared write-readiness check failed.';
                    elseif (($check['ok'] ?? null) !== true) $unknown[] = 'A shared write-readiness check is incomplete.';
                }
                if ($migrations === null || $migrations === []) $unknown[] = 'Commerce Core schema installation is not verified.';
                else foreach ($migrations as $migration) {
                    if (($migration['status'] ?? null) !== 'APPLIED') { $blocked[] = 'Commerce Core migrations need review.'; break; }
                }
                if (($native['catalog'] ?? null) === false) $blocked[] = 'No active item catalog is available.';
                elseif (($native['catalog'] ?? null) !== true) $unknown[] = 'The active item catalog is not verified.';
                if ($key !== 'market') {
                    if (($validation['serial']['allocation_allowed'] ?? null) === false) $blocked[] = 'Item serial allocation is not allowed.';
                    elseif (($validation['serial']['allocation_allowed'] ?? null) !== true) $unknown[] = 'Item serial allocation permission is not verified.';
                }
                if (($native['priceable'] ?? null) === false) $blocked[] = 'No permitted pricing currency is available.';
            }
            $state = $disabled ? 'disabled' : ($blocked ? 'blocked' : ($unknown ? 'not_verified' : 'ready'));
            $reasons = array_values(array_unique(array_merge($disabled, $blocked, $unknown)));
            $rows[$key] = [
                'label'=>$label, 'state'=>$state,
                'status'=>['disabled'=>'Disabled', 'blocked'=>'Blocked', 'not_verified'=>'Not verified', 'ready'=>'Configuration ready'][$state],
                'reason'=>$reasons ? implode(' ', $reasons) : 'The available configuration and compatibility checks passed.',
                'next'=>$state === 'ready' ? 'Verify operation separately in a controlled test environment.' : ($state === 'disabled' ? 'Review the native feature settings before enabling.' : ($state === 'blocked' ? 'Review the checks below and the feature manager; resolve the reported prerequisites.' : 'Refresh diagnostics and review installation and native feature settings.')),
            ];
        }
        return $rows;
    }
}

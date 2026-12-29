<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Setup;

use WebEngine\Backend\Database\Universal\Commerce\MappingValidator;
use WebEngine\Backend\Commerce\Config\Settings;

/** Coordinates existing setup services; never invents deployment approvals. */
final class GuidedSetup
{
    private $core;
    private $approveSerial;
    private const DETECTED = ['profile','game_database','account_database','item_bytes','codec','codec_layout','mappings','currencies','serial','disconnect_procedure','offline_activity'];

    private static function canonical($value)
    {
        if (!is_array($value)) return $value;
        if ($value !== [] && array_keys($value) !== range(0, count($value)-1)) ksort($value);
        foreach ($value as $key => $entry) $value[$key] = self::canonical($entry);
        return $value;
    }

    private function stage(string $label, callable $operation)
    {
        try { return $operation(); }
        catch (\Throwable $error) {
            throw new \DomainException('Easy Setup stopped while '.$label.'. Reload Setup to verify the saved state before retrying. Check Warnings & diagnostics and database permissions. Earlier completed Core migrations may remain applied; existing products and player data were not removed.', 0, $error);
        }
    }

    public function __construct($core, ?callable $approveSerial = null)
    {
        $this->core = $core;
        $this->approveSerial = $approveSerial;
    }

    public function run(string $actor, string $ip, array $options = [], ?array $declared = null): array
    {
        foreach (['setup_activate','setup_recipes','setup_preview','setup_replace_active','setup_custom','setup_format_verified','setup_approve_serial','setup_allow_unreviewed_serial'] as $option) {
            if (array_key_exists($option, $options) && !in_array($options[$option], ['0','1'], true)) throw new \DomainException('Choose a valid Easy Setup option. Reload Setup and use its checkboxes.');
        }
        $preview = ($options['setup_preview'] ?? '0') === '1';
        $activate = ($options['setup_activate'] ?? '1') === '1';
        $steps = [];
        $before = $this->core->settings();
        if (array_key_exists('setup_revision', $options)) {
            if (!is_string($options['setup_revision'])) throw new \DomainException('Reload Setup before submitting this form.');
            \WebEngine\Backend\Config\Repository::assertRevision($before, $options['setup_revision']);
        }
        if ($declared !== null) {
            $declared = Settings::validate($declared);
            Settings::assertFormatApproval($declared);
        }
        $wasActive = !empty($before['enabled']) || !empty(array_filter($before['subsystems'] ?? []));
        // Read first: failed discovery must not create tables or change settings.
        $report = $this->stage('detecting server mappings', function (): array { return $this->core->autoDetect(); });
        if (!isset($report['settings']) || !is_array($report['settings'])) {
            throw new \DomainException('Server detection did not return a configuration. Nothing was saved.');
        }
        foreach (['profile','game_database','account_database','item_bytes','codec','mappings','currencies','serial'] as $required) {
            if (!array_key_exists($required, $report['settings'])) throw new \DomainException('Server detection returned an incomplete configuration. Nothing was saved. Check metadata access in Warnings & diagnostics, then retry.');
        }
        $steps[] = ['label'=>'Detect server and database mappings', 'status'=>'passed'];
        // Detection returns default-filled settings. Only adopt fields it owns.
        $next = array_replace($before, array_intersect_key($report['settings'], array_flip(self::DETECTED)));
        if ($declared !== null) {
            $next = $declared;
            $steps[] = ['label'=>'Apply explicitly supplied deployment settings', 'status'=>'passed'];
        }
        $next['enabled'] = false;
        $next['subsystems'] = Settings::defaults()['subsystems'];
        // Guided setup never grants a new unsafe serial approval.
        $next['allow_unreviewed_serial_allocator'] = !empty($before['allow_unreviewed_serial_allocator']);
        if (array_key_exists('setup_allow_unreviewed_serial', $options)) {
            $next['allow_unreviewed_serial_allocator'] = $options['setup_allow_unreviewed_serial'] === '1';
        }
        $next['format_verified'] = false;
        $next['format_evidence'] = '';
        // A prior tested approval applies only to exactly the same native layout.
        $sameLayout = false;
        try {
            $oldMapping = MappingValidator::validate($before);
            $newMapping = MappingValidator::validate($next);
            $sameLayout = true;
            foreach (['profile', 'game_database', 'account_database', 'item_bytes', 'codec', 'codec_layout', 'mappings', 'multi_warehouse', 'warehouse_extension'] as $key) {
                if (self::canonical($oldMapping[$key] ?? null) !== self::canonical($newMapping[$key] ?? null)) $sameLayout = false;
            }
            if ($sameLayout && !empty($before['format_verified'])) {
                Settings::assertFormatApproval($before);
                $next['format_verified'] = true;
                $next['format_evidence'] = $before['format_evidence'];
            }
        } catch (\DomainException $ignored) {
            // Invalid old approvals never authorize automatic activation.
            $next['format_verified'] = false;
            $next['format_evidence'] = '';
        }
        // An operator may supply tested deployment evidence in this same request.
        // Discovery itself never grants approval or an unsafe serial override.
        if (($options['setup_format_verified'] ?? '0') === '1') {
            if (!is_string($options['setup_format_evidence'] ?? null)) throw new \DomainException('Supply tested deployment format evidence.');
            $next['format_verified'] = true;
            $next['format_evidence'] = trim($options['setup_format_evidence']);
            Settings::assertFormatApproval($next);
        }
        $next = Settings::validate($next);
        // Discovery may take time. Never migrate or save over a changed configuration.
        $assertUnchanged = function () use ($before): void {
            if (self::canonical($before) !== self::canonical($this->core->settings())) {
                throw new \DomainException('Configuration changed during setup. Reload before retrying. No setup settings were saved. Earlier completed migrations may remain applied.');
            }
        };
        $assertUnchanged();
        if (($options['setup_approve_serial'] ?? '0') === '1') {
            if (!$preview) {
                $this->stage('registering the operator-approved serial allocator fingerprint', function () use ($next): void {
                    if ($this->approveSerial === null) throw new \DomainException('Serial contract registration is unavailable.');
                    call_user_func($this->approveSerial, $next);
                });
            }
            $steps[] = ['label'=>$preview ? 'Serial contract registration requested (preview does not register)' : 'Register operator-approved serial allocator fingerprint', 'status'=>$preview ? 'attention' : 'passed'];
        }
        $migrated = [];
        $migrationStatus = [];
        if ($preview) {
            $migrationStatus = $this->stage('reading Core table status', function (): array { return $this->core->migrations()->status(); });
        } else {
            $migrated = $this->stage('creating or verifying Core tables', function () use ($actor, $ip): array { return $this->core->migrations()->apply($actor, $ip); });
        }
        $steps[] = ['label'=>$preview ? 'Read Core table status (no changes)' : 'Create or verify isolated Core tables', 'status'=>'passed'];
        $remaining = [];
        $validation = $this->stage('checking database compatibility', function () use ($next): array { return $this->core->validateCompatibility($next); });
        $steps[] = ['label'=>'Check database compatibility', 'status'=>!empty($validation['compatible']) ? 'passed' : 'attention'];
        foreach ($validation['errors'] ?? [] as $error) $remaining[] = (string)$error;
        if (empty($validation['compatible'])) $remaining[] = 'Database mappings need attention. Open Warnings & diagnostics.';
        if (empty($next['format_verified'])) $remaining[] = 'The detected item layout has no tested approval. Supply deployment format evidence in Configure Commerce Core; metadata alone cannot verify GameServer encoding.';
        if (empty($validation['serial']['contract_verified']) && empty($validation['serial']['override_active'])) $remaining[] = 'The item serial generator needs a trusted contract. Open Warnings & diagnostics.';
        $activeCatalog = null;
        try {
            $activeCatalog = $this->core->catalog()->active();
            if (!$activeCatalog) $remaining[] = 'Import and activate your server item definitions in Item catalog & media.';
        } catch (\Throwable $error) {
            $remaining[] = 'The active item catalog could not be checked. Review Item catalog & media and database permissions.';
        }
        $steps[] = ['label'=>'Check active item definitions', 'status'=>$activeCatalog ? 'passed' : 'attention'];
        $requested = ['storage'=>true, 'economy'=>true, 'recipes'=>($options['setup_recipes'] ?? '1') === '1'];
        foreach ($requested as $name => $enabled) {
            if ($enabled && empty($validation['subsystems'][$name]['compatible'])) $remaining[] = ucfirst($name).' compatibility needs attention in Warnings & diagnostics.';
        }
        if ($preview) foreach ($migrationStatus as $row) {
            if (($row['status'] ?? '') !== 'APPLIED') {
                $remaining[] = 'Core tables need setup or migration review. Preview never creates or updates tables.';
                break;
            }
        }
        if ($preview && !$migrationStatus) $remaining[] = 'Core migration status could not be verified. Open Warnings & diagnostics before applying setup.';
        if (!$remaining && $activate) {
            $candidate = $next;
            $candidate['enabled'] = true;
            $candidate['subsystems'] = $requested;
            $activeValidation = $this->stage('checking final write readiness', function () use ($candidate): array { return $this->core->validateCompatibility($candidate); });
            if (empty($activeValidation['compatible']) || empty($activeValidation['diagnostics']['ok']) || !empty($activeValidation['diagnostics']['read_only'])) {
                $remaining[] = 'Final write-readiness checks did not pass. Review Warnings & diagnostics; activation was not saved.';
                $validation = $activeValidation;
            } else {
                $next = $candidate;
                $validation = $activeValidation;
            }
            $steps[] = ['label'=>'Check final write readiness', 'status'=>$remaining ? 'attention' : 'passed'];
        }
        $remaining = array_values(array_unique($remaining));
        $saved = false;
        $changed = self::canonical($before) !== self::canonical($next);
        // Never replace an active configuration with a blocked candidate.
        $preserved = $wasActive && ($remaining || ($changed && ($options['setup_replace_active'] ?? ($activate ? '1' : '0')) !== '1'));
        if ($preserved && !$remaining && !$preview) $remaining[] = 'Existing active configuration was preserved. Select Update my active configuration and run setup to apply the requested changes.';
        $assertUnchanged();
        if (!$preview && !$preserved && $changed) {
            $this->stage('saving the checked configuration (reload Setup to verify saved state before retrying)', function () use ($next, $actor, $ip): void {
                $this->core->saveSettings($next, $actor, $ip);
            });
            $saved = true;
            $steps[] = ['label'=>'Save checked configuration', 'status'=>'passed'];
        }
        $state = $preview ? 'preview' : ($preserved ? 'preserved' : ($remaining ? 'attention' : ($activate ? 'ready' : 'draft')));
        $messages = [
            'preview'=>'Read-only setup check finished. No tables, settings, products or player data were changed.',
            'preserved'=>'Setup did not replace your active configuration. Review the results below; runtime safety checks still apply.',
            'attention'=>'A disabled configuration was saved or retained. Resolve the requirements below before activation.',
            'ready'=>'Easy setup completed. Selected Core subsystems are enabled. Existing feature settings and content were preserved.',
            'draft'=>'Easy setup completed as a disabled draft. Existing content was preserved.',
        ];
        return [
            'message' => $messages[$state],
            'settings' => $saved ? $next : $before,
            'validation' => $validation,
            'easy_setup' => ['complete'=>!$remaining, 'state'=>$state, 'preview'=>$preview, 'saved'=>$saved,
                'preserved'=>(bool)$preserved, 'unchanged'=>!$changed, 'remaining'=>$remaining, 'migrated'=>$migrated,
                'migration_status'=>$migrationStatus, 'steps'=>$steps, 'candidate'=>$next,
                'options'=>['setup_activate'=>$activate, 'setup_recipes'=>$requested['recipes']]],
        ];
    }
}
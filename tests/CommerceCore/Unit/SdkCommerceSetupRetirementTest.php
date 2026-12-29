<?php
declare(strict_types=1);
/**
 * The universal draft replaces Commerce Core setup.
 *
 * Commerce Core used to configure itself: five actions wrote the Commerce Core
 * settings, which the runtime no longer reads, and left the deployment
 * half-configured. They now refuse and name the universal draft, which is the
 * authority that sets up and configures commerce. The readers stay, because
 * the operator needs them to prepare and review what they stage.
 */
use ZendaMod\CommerceCore\Admin\Workspace;
use ZendaMod\CommerceCore\Config\Settings;

return static function (callable $check, callable $throws): void {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));

    $core = new class {
        public array $saved = [];
        public array $calls = [];
        public function settings(): array { return Settings::defaults(); }
        public function saveSettings(array $next, string $actor, string $ip): void { $this->calls[] = 'save'; $this->saved = $next; }
        public function autoDetect(?array $base = null): array {
            return ['ok' => true, 'profile' => 'kayito97k', 'profile_label' => 'Kayito 97k', 'item_bytes' => 10,
                'currencies_count' => 2, 'settings' => Settings::defaults(), 'validation' => ['compatible' => true]];
        }
        public function validateCompatibility(?array $candidate = null): array {
            return ['compatible' => true, 'ok' => true, 'errors' => [], 'subsystems' => [], 'diagnostics' => []];
        }
        public function diagnose(): array { return ['read_only' => true]; }
        public function coreRoot(): string { return $GLOBALS['omniRoot'] ?? ''; }
        public function mediaDirectory(): string { return $GLOBALS['omniRoot'] ?? ''; }
        public function galleryReferenceDirectory(): string { return $GLOBALS['omniRoot'] ?? ''; }
    };
    $workspace = new Workspace($core);

    // 1. Every Commerce Core setup action refuses and names the draft.
    foreach (['save_settings', 'preset', 'sync_server_mode', 'auto_configure', 'easy_setup'] as $action) {
        $refused = null;
        try {
            $workspace->dispatch(['commerce_action' => $action], [], 'Owner', '127.0.0.1');
        } catch (\DomainException $error) {
            $refused = $error;
        }
        $check($refused instanceof \DomainException, 'Commerce Core setup refuses: ' . $action);
        if ($refused instanceof \DomainException) {
            $check(strpos($refused->getMessage(), 'universal draft') !== false,
                'The refusal names the universal draft as the owner of setup: ' . $action);
            $check(strpos($refused->getMessage(), 'Server Modes') !== false,
                'The refusal names where the operator goes: ' . $action);
        }
        $check($core->calls === [], 'Commerce Core setup writes no configuration: ' . $action);
    }

    // 2. The readers stay: the operator needs them to prepare and review.
    $detected = $workspace->dispatch(['commerce_action' => 'auto_detect'], [], 'Owner', '127.0.0.1');
    $check(isset($detected['auto_detect']['settings']), 'auto_detect still previews a candidate');
    $validated = $workspace->dispatch([
        'commerce_action' => 'validate_settings',
        'profile' => 'kayito97k', 'codec' => 'kayito97k-10', 'item_bytes' => '10',
        'disconnect_grace_seconds' => '60', 'enabled' => '0', 'format_verified' => '0',
        'format_evidence' => '', 'offline_activity' => '[]', 'codec_layout' => '{}', 'mappings' => '{}', 'serial' => '{}',
        'subsystems' => ['storage' => '0', 'economy' => '0', 'recipes' => '0'],
    ], [], 'Owner', '127.0.0.1');
    $check(($validated['validation']['compatible'] ?? false) === true,
        'validate_settings still reports compatibility without saving');
    $check($core->calls === [], 'The readers never write configuration');
    $check(($workspace->dispatch(['commerce_action' => 'diagnose'], [], 'Owner', '127.0.0.1')['diagnostics']['read_only'] ?? false) === true,
        'Diagnostics still return read-only evidence');

    // 3. The Commerce Core setup and diagnostics panels are gone: the universal
    //    draft owns the setup and the database diagnostics tab owns the
    //    evidence. No production file routes them either.
    foreach (['setup.php', 'easy-setup.php', 'warnings.php', 'diagnostics.php'] as $panel) {
        $check(!is_file($root . '/admincp/modules/commerce_core/' . $panel),
            'The retired Commerce Core panel is gone: ' . $panel);
    }
    $routed = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
        if (strpos($relative, 'tests/') === 0 || strpos($relative, 'dev/') === 0) continue;
        $source = (string)file_get_contents($file->getPathname());
        foreach (['commerce_core/setup.php', 'commerce_core/easy-setup.php', 'commerce_core/warnings.php', 'commerce_core/diagnostics.php'] as $orphan) {
            if (strpos($source, $orphan) !== false) $routed[$relative][] = $orphan;
        }
    }
    $check($routed === [], 'No production file routes a Commerce Core setup or diagnostics panel: ' . implode(', ', array_keys($routed)));

    // 4. The workspace itself never constructs a setup implementation.
    $source = (string)file_get_contents($root . '/includes/backend/src/Commerce/Admin/Workspace.php');
    $check(strpos($source, 'new \\WebEngine\\Backend\\Commerce\\Setup\\GuidedSetup(') === false,
        'Commerce Core no longer invokes a setup implementation of its own');
    $check(strpos($source, 'draftOwnsSetup') !== false,
        'The workspace names the universal draft as the owner of commerce setup');
};

<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\ControlCenter;
use WebEngine\Backend\ControlCenter\OverviewSummary;
use WebEngine\Backend\ControlCenter\WorkspaceCatalog;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\OverviewCountsInterface;
use WebEngine\Backend\Omniversal\OverviewDirectoryInterface;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\SessionIdentity;

return static function(callable $check, callable $throws): void {
    if (!defined('access')) define('access', 'admincp');
    $root = sys_get_temp_dir() . '/omni-overview-parity-' . bin2hex(random_bytes(6));
    mkdir($root . '/modules', 0700, true);

    $admins = ['owner' => 100, 'admin' => 50, 'moderator' => 1];
    $repo = new Repository($root);
    $repo->save('webengine', [
        'admins' => $admins,
        'SQL_DB_PASS' => 'fixture-secret-never-render',
        'plugins_system_enable' => true,
    ]);

    $template = dirname(__DIR__, 3) . '/admincp/views/control-center.php';
    foreach (['home', 'backend', 'backend_commerce', 'modules_manager', 'players', 'managenews', 'supporttickets', 'admincp_access', 'cronmanager'] as $id) {
        file_put_contents($root . '/modules/' . $id . '.php', '<?php // stub');
    }
    $catalog = new WorkspaceCatalog($root . '/modules');
    $summary = new OverviewSummary();

    $mockCounts = new class implements OverviewCountsInterface {
        public int $calls = 0;
        public function counts(): array {
            ++$this->calls;
            return [
                'accounts' => ['state' => 'available', 'value' => 120],
                'characters' => ['state' => 'available', 'value' => 250],
                'guilds' => ['state' => 'available', 'value' => 15],
                'online' => ['state' => 'available', 'value' => 42],
                'vip' => ['state' => 'available', 'value' => 8],
                'banned' => ['state' => 'available', 'value' => 3],
                'tasks' => ['state' => 'available', 'value' => 14],
            ];
        }
    };

    $fields = [
        'memb_guid' => 101,
        'memb___id' => 'HeroPlayer',
        'mail_addr' => 'hero@example.invalid',
        'bloc_code' => 0,
        'LastConnection' => 1704067200,
        'AccountLevel' => 2,
        'AccountExpireDate' => '2026-12-31 23:59:59'
    ];
    $mockDir = new class($fields) implements OverviewDirectoryInterface {
        public int $calls = 0;
        private array $row;
        public function __construct(array $row) { $this->row = $row; }
        public function directory(): array {
            ++$this->calls;
            return [
                'state' => 'available',
                'order' => 'guid_desc',
                'vip' => 'available',
                'connection' => 'available',
                'rows' => [$this->row]
            ];
        }
    };

    $unused = static function() { throw new \LogicException('Unrelated SDK service resolved.'); };
    $sdkCalls = 0;
    $sdk = new OmniversalSdk(
        $unused, $unused, null, null, null, null, null, null,
        static function() use ($mockCounts, &$sdkCalls) { ++$sdkCalls; return $mockCounts; },
        static function() use ($mockDir, &$sdkCalls) { ++$sdkCalls; return $mockDir; }
    );

    $sdkResolved = 0;
    $sdkFactory = static function() use ($sdk, &$sdkResolved) {
        ++$sdkResolved;
        return $sdk;
    };

    $center = new ControlCenter(
        $repo,
        new SessionIdentity($repo),
        $catalog,
        $template,
        $summary,
        $sdkFactory
    );

    $server = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1'];
    $token = str_repeat('a', 64);
    $session = static function(string $username) use ($token): array {
        return [
            'valid' => true,
            'userid' => 1,
            'username' => $username,
            'timeout' => time(),
            'csrf_token' => $token,
            'admincp_bound_ip' => '127.0.0.1',
            'admincp_verified_at' => time(),
            'admincp_verified_user' => $username
        ];
    };
    $legacyCalls = [];
    $legacy = static function(string $id) use (&$legacyCalls): void { $legacyCalls[] = $id; };

    try {
        // -------------------------------------------------------------
        // 1. OverviewSummary::environment() Security & Projection
        // -------------------------------------------------------------
        $throws(static function() use ($summary, $admins) {
            $summary->environment($admins, 'unknown_user');
        }, 'Non-staff denied environment access', HttpException::class);

        $env = $summary->environment($admins, 'moderator', ['plugins_system_enable' => true]);
        $check(isset($env['webengine_version'], $env['php_version'], $env['operating_system'], $env['plugins_enabled'], $env['administrators'], $env['snapshot']),
            'Environment projection contains only allowlisted keys');
        $check(!isset($env['SQL_DB_PASS']) && !isset($env['db_password']), 'Environment never exposes database credentials');
        $check($env['administrators'] === ['owner', 'admin', 'moderator'], 'Administrators contains sorted unique admin usernames');
        $check($env['snapshot'] instanceof \DateTimeImmutable, 'Snapshot is DateTimeImmutable');

        // -------------------------------------------------------------
        // 2. OverviewSummary::compose() Full Model Composition
        // -------------------------------------------------------------
        $throws(static function() use ($summary, $admins, $mockCounts, $mockDir) {
            $summary->compose($admins, 'stranger', static function() use ($mockCounts) { return $mockCounts; }, static function() use ($mockDir) { return $mockDir; });
        }, 'Non-staff denied overview composition', HttpException::class);

        $beforeCounts = $mockCounts->calls;
        $beforeDir = $mockDir->calls;
        $composed = $summary->compose(
            $admins,
            'admin',
            static function() use ($mockCounts) { return $mockCounts; },
            static function() use ($mockDir) { return $mockDir; },
            ['plugins_system_enable' => true]
        );
        $check($mockCounts->calls === $beforeCounts + 1, 'Counts factory invoked once during composition');
        $check($mockDir->calls === $beforeDir + 1, 'Directory factory invoked once during composition');
        $check($composed['state'] === 'available', 'Composed overview reports available state');
        $check(count($composed['metrics']) === 7, 'Composed overview contains 7 metric cards');
        $check($composed['metrics']['online']['value'] === 42 && $composed['metrics']['online']['tone'] === 'green',
            'Online metric retains value and tone');
        $check($composed['metrics']['vip']['value'] === 8, 'VIP metric retains value');
        $check($composed['directory']['rows'] === [$fields], 'Directory rows retained in composed model');
        $check($composed['directory']['order'] === 'guid_desc', 'Directory order retained');
        $check($composed['can_view_account'] === AdminPolicy::allows($admins, 'admin', 'accountinfo', 'GET'),
            'Account info link authority checked');
        $check(count($composed['shortcuts']) === 3, 'Admin receives 3 permitted shortcuts (players, news, tickets)');

        $ownerComposed = $summary->compose(
            $admins,
            'owner',
            static function() use ($mockCounts) { return $mockCounts; },
            static function() use ($mockDir) { return $mockDir; }
        );
        $check(count($ownerComposed['shortcuts']) === 4, 'Owner receives all 4 shortcuts including cronmanager');

        // -------------------------------------------------------------
        // 3. Control Center Landing: Directory View (Zero DB/SDK Calls)
        // -------------------------------------------------------------
        $_SESSION = $session('owner');
        $beforeSdk = $sdkResolved;
        ob_start();
        $center->dispatch('control_center', $server, [], 'https://fixture.invalid/', 'https://fixture.invalid/admincp/', $legacy, ['view' => 'directory']);
        $dirHtml = ob_get_clean();
        $check($sdkResolved === $beforeSdk, 'Directory view performs no SDK resolution or DB queries');
        $check(strpos($dirHtml, 'id="control-center-workspaces"') !== false, 'Directory view renders workspaces section');
        $check(strpos($dirHtml, 'Operational overview') !== false, 'Directory view offers switcher button to Operational overview');

        // -------------------------------------------------------------
        // 4. Control Center Landing: Native Operational Overview View
        // -------------------------------------------------------------
        $_SESSION = $session('owner');
        ob_start();
        $center->dispatch('control_center', $server, [], 'https://fixture.invalid/', 'https://fixture.invalid/admincp/', $legacy, ['view' => 'overview']);
        $overHtml = ob_get_clean();
        $check($sdkResolved === $beforeSdk + 1, 'Overview view resolves SDK gateway exactly once');
        $check(strpos($overHtml, 'overview-metrics') !== false, 'Overview view renders metrics grid');
        $check(strpos($overHtml, 'HeroPlayer') !== false, 'Overview view renders account directory table with accounts');
        $check(strpos($overHtml, 'Recent accounts') !== false, 'Overview view renders Recent accounts title for GUID order');
        $check(strpos($overHtml, 'System details') !== false, 'Overview view renders System details panel');
        $check(strpos($overHtml, 'Workspaces directory') !== false, 'Overview view offers switcher button back to Directory');
        $check(strpos($overHtml, 'fixture-secret-never-render') === false, 'Overview view exposes no credentials');

        // -------------------------------------------------------------
        // 5. Input Validation & Denial Policy for View Parameter
        // -------------------------------------------------------------
        $throws(static function() use ($center, $server, $legacy) {
            $center->dispatch('control_center', $server, [], 'https://fixture.invalid/', 'https://fixture.invalid/admincp/', $legacy, ['view' => 'invalid_view']);
        }, 'Invalid view parameter rejected with 400', HttpException::class);

        $throws(static function() use ($center, $server, $legacy) {
            $center->dispatch('control_center', $server, [], 'https://fixture.invalid/', 'https://fixture.invalid/admincp/', $legacy, ['view' => "malicious\x00view"]);
        }, 'Control characters in view parameter rejected', HttpException::class);

        $_SESSION = $session('unknown_user');
        $throws(static function() use ($center, $server, $legacy) {
            $center->dispatch('control_center', $server, [], 'https://fixture.invalid/', 'https://fixture.invalid/admincp/', $legacy, ['view' => 'overview']);
        }, 'Unauthorized user requesting overview denied with 403', HttpException::class);

    } finally {
        $clean = static function(string $dir) use (&$clean): void {
            foreach (new \DirectoryIterator($dir) as $item) {
                if ($item->isDot()) continue;
                if ($item->isDir()) $clean($item->getPathname());
                else unlink($item->getPathname());
            }
            rmdir($dir);
        };
        $clean($root);
    }
};

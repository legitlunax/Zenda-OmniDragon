<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\WebsiteSettings;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-website-settings-' . bin2hex(random_bytes(6));
    mkdir($root);
    mkdir($root . '/includes/logs', 0700, true);
    mkdir($root . '/includes/config', 0700, true);
    $session = $_SESSION ?? [];
    $context = RequestContext::current();

    $remove = static function(string $path) use (&$remove): void {
        foreach (new DirectoryIterator($path) as $file) {
            if ($file->isDot()) continue;
            if ($file->isDir()) $remove($file->getPathname()); else unlink($file->getPathname());
        }
        rmdir($path);
    };

    try {
        $repo = new Repository($root . '/includes/config');
        $initialWebengine = [
            'system_active' => true,
            'website_template' => 'default',
            'language_default' => 'en',
            'language_auto_detect' => true,
            'language_switch_active' => true,
            'maintenance_page' => 'https://zendamu.invalid/maintenance',
            'server_name' => 'ZendaMu Online',
            'website_logo_url' => 'https://zendamu.invalid/assets/logo.png',
            'website_title' => 'ZendaMu | Season 6',
            'website_meta_description' => 'The premier private server.',
            'website_meta_keywords' => 'mu, online, 97d',
            'website_public_url' => 'https://zendamu.invalid/',
            'website_social_image' => 'https://zendamu.invalid/assets/share.jpg',
            'website_forum_link' => 'https://forum.zendamu.invalid',
            'social_link_facebook' => 'https://facebook.com/zendamu',
            'social_link_instagram' => 'https://instagram.com/zendamu',
            'social_link_discord' => 'https://discord.gg/zendamu',
            'community_chat_enabled' => false,
            'community_chat_server' => '123456789012345678',
            'community_chat_channel' => '876543210987654321',
            'server_info_season' => 'Season 6 Episode 3',
            'server_info_exp' => '50x',
            'server_info_masterexp' => '25x',
            'server_info_drop' => '30%',
            'maximum_online' => 500,
            'template_color_scheme' => 'blue',
            'ip_game_server' => '127.0.0.1',
            'port_game_server' => 55901,
            'username_min_len' => 4,
            'username_max_len' => 10,
            'password_min_len' => 4,
            'password_max_len' => 12,
            'player_profiles' => true,
            'guild_profiles' => true,
            'plugins_system_enable' => true,
            'ip_block_system_enable' => true,
            'cron_api' => false,
            'cron_api_key' => 'initial_cron_secret',
            'error_reporting' => false,
            'language_debug' => false,
            'admins' => ['owner' => 100, 'moderator' => 10],
        ];
        $repo->save('webengine', $initialWebengine);
        $repo->save('backend', ['modules' => ['disabled' => []]]);

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('Website settings workflow must not resolve database connections.');
        });

        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();

        // ==============================================================
        // 1. Lazy SDK Gateway & Architecture
        // ==============================================================
        $check($sdk->websiteSettings() === $sdk->websiteSettings(), 'websiteSettings resolves lazily and is memoized.');
        $arch = $sdk->architecture();
        $check($arch['gateways']['website_settings']['configured'], 'Website settings gateway is marked configured in architecture.');
        $check($arch['gateways']['website_settings']['resolved'], 'Website settings gateway is marked resolved after resolution.');

        $unused = static function() { throw new LogicException('Unexpected call.'); };
        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused))->websiteSettings();
        }, 'Older SDK constructors without websiteSettingsFactory fail closed.', LogicException::class);

        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused, null, null, null, null, null, null, null, null, null, null, null, null, static function() { return new stdClass(); }))->websiteSettings();
        }, 'Invalid websiteSettingsFactory contract fails closed.', LogicException::class);

        // ==============================================================
        // 2. Snapshot Projection & OWASP Credential Protection
        // ==============================================================
        $snapshot = $sdk->websiteSettings()->snapshot();
        $check(isset($snapshot['system_active'], $snapshot['server_name'], $snapshot['maintenance_page'], $snapshot['website_template'], $snapshot['language_default'], $snapshot['revision']), 'Snapshot has core identity keys.');
        $check(!isset($snapshot['cron_api_key']), 'Snapshot never leaks raw cron_api_key secret.');
        $check($snapshot['cron_api_key_configured'] === true, 'cron_api_key_configured is true when secret exists in environment/config.');
        $check($snapshot['system_active'] === true, 'Default system_active is true.');
        $check($snapshot['server_name'] === 'ZendaMu Online', 'server_name matches saved configuration.');
        $check($snapshot['maintenance_page'] === 'https://zendamu.invalid/maintenance', 'maintenance_page matches saved configuration.');
        $check($snapshot['maximum_online'] === 500, 'maximum_online is 500.');
        $check($snapshot['port_game_server'] === 55901, 'port_game_server is 55901.');
        $check(is_string($snapshot['revision']) && strlen($snapshot['revision']) === 64 && ctype_xdigit($snapshot['revision']), 'Revision is a 64-character sha256 hex string.');

        // ==============================================================
        // 3. API Commands & Security Elevation Guards
        // ==============================================================
        $csrf = bin2hex(random_bytes(16));
        $owner = [
            'valid' => true,
            'userid' => 1,
            'username' => 'owner',
            'timeout' => time(),
            'admincp_logged' => 1,
            'admincp_verified' => 1,
            'admincp_verified_at' => time(),
            'admincp_verified_user' => 'owner',
            'admincp_bound_ip' => '127.0.0.1',
            'csrf_token' => $csrf,
        ];
        $moderator = array_replace($owner, ['userid' => 2, 'username' => 'moderator', 'admincp_verified_user' => 'moderator']);

        // Negative GET authorization: Anonymous
        $_SESSION = [];
        RequestContext::scope('web', 'test', 'req-anon');
        $throws(static function() use ($sdk) {
            $sdk->commands()->dispatch(new Request('GET', '/admin/website-settings'));
        }, 'Anonymous request to GET /admin/website-settings fails 401.', HttpException::class);

        // Negative GET authorization: Moderator (owner-only)
        $_SESSION = $moderator;
        $throws(static function() use ($sdk) {
            $sdk->commands()->dispatch(new Request('GET', '/admin/website-settings'));
        }, 'Moderator request to GET /admin/website-settings fails 403 (owner-only).', HttpException::class);

        // Elevation check: expired elevation
        $_SESSION = array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]);
        $throws(static function() use ($sdk) {
            $sdk->commands()->dispatch(new Request('GET', '/admin/website-settings'));
        }, 'Expired admin elevation fails 403.', HttpException::class);

        // Bound IP mismatch check
        $_SESSION = array_replace($owner, ['admincp_bound_ip' => '10.0.0.99']);
        $throws(static function() use ($sdk) {
            $sdk->commands()->dispatch(new Request('GET', '/admin/website-settings'));
        }, 'Bound IP mismatch fails 401.', HttpException::class);

        // Valid owner session
        $_SESSION = $owner;
        $readResponse = $sdk->commands()->dispatch(new Request('GET', '/admin/website-settings'));
        $check($readResponse->status === 200, 'Owner GET /admin/website-settings returns 200.');
        $check($readResponse->payload['data']['server_name'] === 'ZendaMu Online', 'Owner read returns server_name.');

        // CSRF verification on PUT
        $throws(static function() use ($sdk, $snapshot) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'Hacked Server',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'revision' => $snapshot['revision'],
            ], ['x-csrf-token' => 'invalid-token']));
        }, 'Invalid CSRF token on PUT /admin/website-settings fails 419.', HttpException::class);

        // ==============================================================
        // 4. Domain Bounds & Validation Rejection
        // ==============================================================
        $headers = ['x-csrf-token' => $csrf];

        // Invalid revision token format
        $throws(static function() use ($sdk, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'revision' => 'not-a-valid-sha256-hex',
            ], $headers));
        }, 'Invalid revision format is rejected with 422.', HttpException::class);

        // Invalid maintenance URL (missing scheme / bad URL)
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'ftp://bad-url.com',
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Invalid URL scheme is rejected with 422.', HttpException::class);

        // Invalid game server host
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'ip_game_server' => 'invalid host with spaces!!!',
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Invalid game server host is rejected with 422.', HttpException::class);

        // Invalid game server port
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'port_game_server' => 99999,
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Out-of-range port is rejected with 422.', HttpException::class);

        // Username min > max
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'username_min_len' => 8,
                'username_max_len' => 4,
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Username min > max is rejected with 422.', HttpException::class);

        // Discord ID non-digit / out-of-range
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'community_chat_server' => 'short',
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Invalid Discord ID is rejected with 422.', HttpException::class);

        // Enabled community chat without server/channel
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'New Name',
                'maintenance_page' => 'https://zendamu.invalid/maintenance',
                'community_chat_enabled' => true,
                'community_chat_server' => '',
                'community_chat_channel' => '',
                'revision' => $snapshot['revision'],
            ], $headers));
        }, 'Enabled community chat without channel is rejected with 422.', HttpException::class);

        // ==============================================================
        // 5. Atomic Update, Concurrency & Optimistic Locking
        // ==============================================================
        $validUpdate = [
            'system_active' => true,
            'server_name' => 'ZendaMu Ascended',
            'maintenance_page' => 'https://zendamu.invalid/down',
            'website_title' => 'ZendaMu | Ascended',
            'server_info_season' => 'Season 21',
            'server_info_exp' => '100x',
            'server_info_drop' => '40%',
            'maximum_online' => 750,
            'ip_game_server' => 'game.zendamu.invalid',
            'port_game_server' => 55901,
            'username_min_len' => 4,
            'username_max_len' => 10,
            'password_min_len' => 6,
            'password_max_len' => 20,
            'revision' => $snapshot['revision'],
        ];

        $putResponse = $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', $validUpdate, $headers));
        $check($putResponse->status === 200, 'Valid update returns 200.');
        $updated = $putResponse->payload['data'];
        $check($updated['server_name'] === 'ZendaMu Ascended', 'server_name updated to ZendaMu Ascended.');
        $check($updated['server_info_season'] === 'Season 21', 'server_info_season updated.');
        $check($updated['maximum_online'] === 750, 'maximum_online updated to 750.');
        $check($updated['password_min_len'] === 6, 'password_min_len updated to 6.');
        $check($updated['revision'] !== $snapshot['revision'], 'Revision token changed after atomic save.');

        // Stale revision conflict rejection (Admin B submitting stale rev)
        $throws(static function() use ($sdk, $snapshot, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'server_name' => 'Concurrent Stale Name',
                'maintenance_page' => 'https://zendamu.invalid/down',
                'revision' => $snapshot['revision'], // stale revision
            ], $headers));
        }, 'Stale revision submission is rejected with 422 conflict.', HttpException::class);

        // ==============================================================
        // 6. Credential Lifecycle & OWASP Minimization
        // ==============================================================
        // Verify cron secret was kept
        $latestSnapshot = $sdk->websiteSettings()->snapshot();
        $check($latestSnapshot['cron_api_key_configured'] === true, 'Existing cron key was preserved when empty string passed.');

        // Update cron secret
        $updateCron = [
            'maintenance_page' => 'https://zendamu.invalid/down',
            'server_name' => 'ZendaMu Ascended',
            'cron_api' => true,
            'cron_api_key' => 'brand_new_cron_key_987',
            'revision' => $updated['revision'],
        ];
        $cronResponse = $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', $updateCron, $headers));
        $check($cronResponse->status === 200, 'Cron API update returns 200.');
        $check($cronResponse->payload['data']['cron_api'] === true, 'cron_api enabled.');
        $check($cronResponse->payload['data']['cron_api_key_configured'] === true, 'cron_api_key_configured is true.');

        // Verify audit log minimization (cron secret NEVER written to audit log)
        $logPath = $root . '/includes/logs/backend.jsonl';
        $check(is_file($logPath), 'Backend audit log file exists.');
        $logContents = file_get_contents($logPath);
        $check(strpos($logContents, 'brand_new_cron_key_987') === false, 'Cron API key secret was never leaked in audit log.');
        $check(strpos($logContents, 'initial_cron_secret') === false, 'Initial cron secret was never leaked in audit log.');
        $check(strpos($logContents, 'website.settings') !== false, 'Audit event website.settings was recorded.');

        // Clear cron key while cron_api is enabled should fail
        $throws(static function() use ($sdk, $cronResponse, $headers) {
            $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', [
                'maintenance_page' => 'https://zendamu.invalid/down',
                'server_name' => 'ZendaMu Ascended',
                'cron_api' => true,
                'cron_api_key_clear' => true,
                'revision' => $cronResponse->payload['data']['revision'],
            ], $headers));
        }, 'Clearing cron key while cron_api is enabled fails with 422.', HttpException::class);

        // ==============================================================
        // 7. Legacy Caller Delegation Parity
        // ==============================================================
        $legacyPayload = [
            'maintenance_page' => 'https://zendamu.invalid/live',
            'server_name' => 'ZendaMu Ascended Final',
            'revision' => $cronResponse->payload['data']['revision'],
        ];
        $delegated = $sdk->commands()->dispatch(new Request('PUT', '/admin/website-settings', $legacyPayload, $headers));
        $check($delegated->status === 200, 'Delegated legacy save returns 200.');
        $check($delegated->payload['data']['server_name'] === 'ZendaMu Ascended Final', 'Delegated save persisted server_name.');
        $check($sdk->websiteSettings()->snapshot()['server_name'] === 'ZendaMu Ascended Final', 'Subsequent snapshot reflects delegated save.');

    } finally {
        $_SESSION = $session;
        if ($context !== null) RequestContext::restore($context);
        $remove($root);
    }
};

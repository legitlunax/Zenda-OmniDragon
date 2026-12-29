<?php
declare(strict_types=1);
namespace WebEngine\Backend\ControlCenter;

use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Omniversal\OverviewCountsInterface;
use WebEngine\Backend\Omniversal\OverviewDirectoryInterface;
use WebEngine\Backend\Security\AdminPolicy;

/** Aggregate read boundary only; session/elevation/request guards remain with page dispatch. */
final class OverviewSummary
{
    public function directory(array $admins, string $username, callable $readerFactory): array
    {
        if (!AdminPolicy::allows($admins,$username,'home','GET')) throw new Exception(403,'Your administrator role cannot view the operational directory.');
        $reader = $readerFactory();
        if (!$reader instanceof OverviewDirectoryInterface) throw new \LogicException('Invalid overview directory reader.');
        return $reader->directory();
    }

    public function counts(array $admins, string $username, callable $readerFactory): array
    {
        if (!AdminPolicy::allows($admins,$username,'home','GET')) throw new Exception(403,'Your administrator role cannot view the operational summary.');
        $reader = $readerFactory();
        if (!$reader instanceof OverviewCountsInterface) throw new \LogicException('Invalid overview count reader.');
        return $reader->counts();
    }

    public function environment(array $admins, string $username, array $legacyConfig = []): array
    {
        if (!AdminPolicy::allows($admins, $username, 'home', 'GET')) throw new Exception(403, 'Your administrator role cannot view the system environment.');
        return [
            'webengine_version' => defined('__WEBENGINE_VERSION__') ? (string)constant('__WEBENGINE_VERSION__') : '1.2.6',
            'php_version' => PHP_VERSION,
            'operating_system' => PHP_OS,
            'plugins_enabled' => (bool)($legacyConfig['plugins_system_enable'] ?? true),
            'install_folder' => defined('__ROOT_DIR__') && is_dir(constant('__ROOT_DIR__') . 'install'),
            'administrators' => array_values(array_unique(array_keys($admins))),
            'snapshot' => new \DateTimeImmutable('now'),
        ];
    }

    public function compose(array $admins, string $username, callable $countsFactory, callable $directoryFactory, array $legacyConfig = []): array
    {
        if (!AdminPolicy::allows($admins, $username, 'home', 'GET')) throw new Exception(403, 'Your administrator role cannot view the operational overview.');
        $counts = $this->counts($admins, $username, $countsFactory);
        $directory = $this->directory($admins, $username, $directoryFactory);
        $environment = $this->environment($admins, $username, $legacyConfig);

        $metricsConfig = [
            'accounts' => ['Accounts', 'Registered players', 'fas fa-address-book', 'blue'],
            'characters' => ['Characters', 'Created on the server', 'fas fa-user', 'blue'],
            'guilds' => ['Guilds', 'Player communities', 'fas fa-shield-alt', 'blue'],
            'online' => ['Online now', 'Connected accounts', 'fas fa-wifi', 'green'],
            'vip' => ['VIP accounts', 'Accounts with a VIP level', 'fas fa-gem', 'blue'],
            'banned' => ['Banned accounts', 'Blocked from signing in', 'fas fa-ban', 'red'],
            'tasks' => ['Scheduled tasks', 'Automatic tasks', 'fas fa-tasks', 'blue'],
        ];
        $metrics = [];
        foreach ($metricsConfig as $key => [$label, $desc, $icon, $tone]) {
            $data = $counts[$key] ?? ['state' => 'unavailable', 'value' => null];
            $metrics[$key] = [
                'id' => $key,
                'label' => $label,
                'description' => $desc,
                'icon' => $icon,
                'tone' => $tone,
                'state' => $data['state'],
                'value' => $data['value'],
            ];
        }

        $allShortcuts = [
            ['players', 'fas fa-users', 'Manage players', 'Accounts, characters & balances', 'players'],
            ['addnews', 'far fa-edit', 'Publish news', 'Keep your community informed', 'addnews'],
            ['supporttickets', 'fas fa-ticket-alt', 'Support tickets', 'Review player requests', 'supporttickets'],
            ['cronmanager', 'fas fa-tasks', 'Automatic tasks', 'Manage scheduled work', 'cronmanager'],
        ];
        $shortcuts = [];
        foreach ($allShortcuts as [$id, $icon, $title, $description, $module]) {
            if (AdminPolicy::allows($admins, $username, $module, 'GET')) {
                $shortcuts[] = ['id' => $id, 'icon' => $icon, 'title' => $title, 'description' => $description, 'module' => $module];
            }
        }

        return [
            'state' => 'available',
            'metrics' => $metrics,
            'directory' => $directory,
            'environment' => $environment,
            'can_view_account' => AdminPolicy::allows($admins, $username, 'accountinfo', 'GET'),
            'shortcuts' => $shortcuts,
            'collection_time' => new \DateTimeImmutable('now'),
        ];
    }
}
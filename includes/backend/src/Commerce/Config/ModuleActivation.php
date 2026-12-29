<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Config;

use WebEngine\Backend\Config\Repository;

/**
 * The activation of the commerce modules a player may reach.
 *
 * Every module owns its own configuration file, and a page that offers a
 * destination asks the owner of that configuration whether the module is
 * enabled. A destination whose module is disabled is not offered at all: the
 * player would only find an error page behind the link.
 */
final class ModuleActivation
{
    /** The module configuration that owns each player module. */
    private const MODULES = [
        'itemmarket' => 'usercp.itemmarket',
        'workshop' => 'usercp.workshop',
    ];

    private Repository $config;
    private string $root;

    public function __construct(Repository $config, string $root = '')
    {
        $this->config = $config;
        $this->root = $root;
    }

    /**
     * Whether the named player module is enabled.
     *
     * A module that never declared an activation switch is enabled: the
     * switch is what an administrator turns off, and a module without one was
     * never disabled.
     */
    public function enabled(string $module): bool
    {
        if ($module === 'webshop') {
            // The Webshop owns two switches: the shop itself and the account
            // page that buys from it. The account page follows its own.
            $settings = WebshopSettings::read(WebshopSettings::path($this->root));
            return $this->switchEnabled($settings['usercp_active'] ?? '1');
        }
        $file = self::MODULES[$module] ?? null;
        if ($file === null) {
            return false;
        }
        $settings = $this->config->xml($file);
        if (!is_array($settings) || !isset($settings['active'])) {
            return true;
        }
        return $this->switchEnabled($settings['active']);
    }

    /** The on/off values a configuration may carry. */
    private function switchEnabled($value): bool
    {
        return in_array($value, ['1', 1, true, 'true'], true);
    }
}

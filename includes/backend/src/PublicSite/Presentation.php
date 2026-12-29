<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/**
 * Presentation data for the public template.
 *
 * `includes/config/navigation.json` and `includes/config/ui.json` hold the
 * navigation structure, the icon registries, the tab definitions and the hero
 * copy that used to be literal arrays inside the view files. Both files are the
 * single source of truth; this class only reads and validates them.
 */
final class Presentation
{
    private const NAVIGATION = '/includes/config/navigation.json';
    private const INTERFACE = '/includes/config/ui.json';

    private static ?self $instance = null;
    private array $navigation;
    private array $interface;
    private array $memo = [];

    public function __construct(array $navigation, array $interface)
    {
        $this->navigation = $navigation;
        $this->interface = $interface;
    }

    public static function instance(?string $root = null): self
    {
        if (self::$instance !== null) return self::$instance;
        $root = $root ?? dirname(__DIR__, 4);
        return self::$instance = new self(self::read($root . self::NAVIGATION, 'Navigation'), self::read($root . self::INTERFACE, 'Interface'));
    }

    public static function forget(): void { self::$instance = null; }

    private static function read(string $path, string $label): array
    {
        if (!is_file($path)) throw new \RuntimeException($label . ' configuration is missing: ' . basename($path));
        $raw = @file_get_contents($path);
        if ($raw === false) throw new \RuntimeException($label . ' configuration cannot be read: ' . basename($path));
        try { $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new \RuntimeException($label . ' configuration contains invalid JSON: ' . basename($path), 0, $e); }
        if (!is_array($data)) throw new \RuntimeException($label . ' configuration must be a JSON object.');
        return $data;
    }

    private function part(array $source, string $section): array
    {
        $value = $source[$section] ?? null;
        if (!is_array($value)) throw new \RuntimeException('Presentation configuration is missing the "' . $section . '" section.');
        return $value;
    }

    private function map(array $source, string $section): array
    {
        $result = [];
        foreach ($this->part($source, $section) as $key => $value) {
            $result[(string)$key] = $value;
        }
        return $result;
    }

    // ------------------------------------------------------------- navigation

    /** @return string[] */
    public function fullWidthPages(): array
    {
        return $this->memo['full_width_pages'] ?? ($this->memo['full_width_pages'] = array_values(array_map('strval', $this->part($this->navigation, 'full_width_pages'))));
    }

    public function isFullWidth(string $page): bool
    {
        return in_array($page, $this->fullWidthPages(), true);
    }

    /** @return array<int, array{key:string,icon:string,route:string}> */
    public function journeySteps(bool $signedIn): array
    {
        $group = $signedIn ? 'member' : 'guest';
        $cacheKey = 'journey:' . $group;
        if (isset($this->memo[$cacheKey])) return $this->memo[$cacheKey];
        $steps = $this->part($this->navigation, 'journey_steps');
        $rows = $steps[$group] ?? null;
        if (!is_array($rows)) throw new \RuntimeException('Presentation configuration is missing the journey group: ' . $group);
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['key'], $row['icon'], $row['route'])) throw new \RuntimeException('Invalid presentation journey step.');
            $result[] = ['key' => (string)$row['key'], 'icon' => (string)$row['icon'], 'route' => (string)$row['route']];
        }
        return $this->memo[$cacheKey] = $result;
    }

    /** @return string[] */
    public function tickerTones(): array
    {
        return $this->memo['ticker_tones'] ?? ($this->memo['ticker_tones'] = array_values(array_map('strval', $this->part($this->navigation, 'ticker_tones'))));
    }

    /** @return array<int, array{key:string,id:string,icon:string}> */
    public function hubSections(): array
    {
        if (isset($this->memo['hub_sections'])) return $this->memo['hub_sections'];
        $result = [];
        foreach ($this->part($this->navigation, 'hub_sections') as $row) {
            if (!is_array($row) || !isset($row['key'], $row['id'], $row['icon'])) throw new \RuntimeException('Invalid presentation hub section.');
            $result[] = ['key' => (string)$row['key'], 'id' => (string)$row['id'], 'icon' => (string)$row['icon']];
        }
        return $this->memo['hub_sections'] = $result;
    }

    /** @return array<string,string> */
    public function accountRoutes(): array
    {
        return $this->memo['account_routes'] ?? ($this->memo['account_routes'] = $this->map($this->navigation, 'account_routes'));
    }

    /**
     * Account actions pair a described action with the destination it opens.
     *
     * An action is exposed only when it is fully described and reachable. An
     * empty descriptor states that the action is not offered, so it is skipped.
     * A half-applied descriptor or a described action without a destination is
     * a configuration error: a silently missing action is indistinguishable
     * from a deliberately removed feature, and an action without a destination
     * would render a link back to the site root.
     *
     * @return array<string,array{0:string,1:string,2:string}>
     */
    public function accountActions(): array
    {
        if (isset($this->memo['account_actions'])) return $this->memo['account_actions'];
        $routes = $this->accountRoutes();
        $result = [];
        foreach ($this->part($this->navigation, 'account_actions') as $key => $row) {
            $key = (string)$key;
            if (!is_array($row)) throw new \RuntimeException('Invalid presentation account action: ' . $key);
            if ($row === []) continue;
            foreach (['label', 'hint', 'icon'] as $field) {
                if (!isset($row[$field]) || is_array($row[$field]) || (string)$row[$field] === '') {
                    throw new \RuntimeException('Invalid presentation account action: ' . $key);
                }
            }
            if (($routes[$key] ?? '') === '') throw new \RuntimeException('Presentation account action has no destination: ' . $key);
            $result[$key] = [(string)$row['label'], (string)$row['hint'], (string)$row['icon']];
        }
        return $this->memo['account_actions'] = $result;
    }

    /** @return array<string,string> */
    public function usercpModuleIcons(): array
    {
        return $this->memo['usercp_modules'] ?? ($this->memo['usercp_modules'] = $this->map($this->navigation, 'usercp_modules'));
    }

    /** @return string[] */
    public function usercpModuleOrder(): array
    {
        return $this->memo['usercp_module_order'] ?? ($this->memo['usercp_module_order'] = array_values(array_map('strval', $this->part($this->navigation, 'usercp_module_order'))));
    }

    // -------------------------------------------------------------- interface

    /** @return array<string,string> */
    public function footerIcons(): array
    {
        return $this->memo['footer_icons'] ?? ($this->memo['footer_icons'] = $this->map($this->interface, 'footer_icons'));
    }

    /** @return array<string,string> */
    public function eventCategoryIcons(): array
    {
        return $this->memo['event_category_icons'] ?? ($this->memo['event_category_icons'] = $this->map($this->interface, 'event_category_icons'));
    }

    /** @return array{enabled:bool,palette:string[]} */
    public function navbarGlow(): array
    {
        if (isset($this->memo['nav_glow'])) return $this->memo['nav_glow'];
        $section = $this->part($this->interface, 'nav_glow');
        if (!isset($section['enabled'], $section['palette']) || !is_array($section['palette'])) throw new \RuntimeException('Presentation configuration is missing the navbar glow.');
        $palette = [];
        foreach ($section['palette'] as $tone) {
            $tone = strtolower(trim((string)$tone));
            if (!preg_match('/^#[0-9a-f]{6}$/D', $tone)) throw new \RuntimeException('Invalid presentation navbar glow tone: ' . $tone);
            $palette[] = $tone;
        }
        if (!$palette) throw new \RuntimeException('Presentation configuration requires at least one navbar glow tone.');
        return $this->memo['nav_glow'] = ['enabled' => (bool)$section['enabled'], 'palette' => $palette];
    }

    /** @return array<string,array{icon:string}> */
    public function infoTabs(): array
    {
        if (isset($this->memo['info_tabs'])) return $this->memo['info_tabs'];
        $result = [];
        foreach ($this->part($this->interface, 'info_tabs') as $key => $row) {
            if (!is_array($row) || !isset($row['icon'])) throw new \RuntimeException('Invalid presentation info tab: ' . $key);
            $result[(string)$key] = ['icon' => (string)$row['icon']];
        }
        return $this->memo['info_tabs'] = $result;
    }

    /** @return array<int, array{enabled:string,type:int,id:string,title:string,info:string,icon:string}> */
    public function downloadSections(): array
    {
        if (isset($this->memo['download_sections'])) return $this->memo['download_sections'];
        $result = [];
        foreach ($this->part($this->interface, 'download_sections') as $row) {
            if (!is_array($row) || !isset($row['enabled'], $row['type'], $row['id'], $row['title'], $row['info'], $row['icon'])) throw new \RuntimeException('Invalid presentation download section.');
            $result[] = [
                'enabled' => (string)$row['enabled'], 'type' => (int)$row['type'], 'id' => (string)$row['id'],
                'title' => (string)$row['title'], 'info' => (string)$row['info'], 'icon' => (string)$row['icon'],
            ];
        }
        return $this->memo['download_sections'] = $result;
    }

    /** @return array<int,string> */
    public function vipTiers(): array
    {
        if (isset($this->memo['vip_tiers'])) return $this->memo['vip_tiers'];
        $tiers = $this->part($this->interface, 'commerce')['vip_tiers'] ?? null;
        if (!is_array($tiers)) throw new \RuntimeException('Presentation configuration is missing the VIP tiers.');
        $result = [];
        foreach ($tiers as $level => $name) $result[(int)$level] = (string)$name;
        return $this->memo['vip_tiers'] = $result;
    }

    /** @return array<string,string> */
    public function itemTooltipLabels(): array
    {
        if (isset($this->memo['item_tooltip'])) return $this->memo['item_tooltip'];
        $result = [];
        foreach ($this->part($this->interface, 'item_tooltip') as $key => $value) $result[(string)$key] = (string)$value;
        return $this->memo['item_tooltip'] = $result;
    }
    public function commerce(): array { return $this->part($this->interface, 'commerce'); }

    public function market(): array { return $this->part($this->interface, 'market'); }

    /** @return array<string,string[]> */
    public function routeStylesheets(): array
    {
        if (isset($this->memo['route_stylesheets'])) return $this->memo['route_stylesheets'];
        $result = [];
        foreach ($this->part($this->interface, 'route_stylesheets') as $route => $files) {
            if (!is_array($files)) throw new \RuntimeException('Invalid presentation stylesheet route: ' . $route);
            $result[(string)$route] = array_values(array_map('strval', $files));
        }
        return $this->memo['route_stylesheets'] = $result;
    }

    /** @return string[] */
    public function homeStylesheets(): array
    {
        return $this->memo['home_stylesheets'] ?? ($this->memo['home_stylesheets'] = array_values(array_map('strval', $this->part($this->interface, 'home_stylesheets'))));
    }

    /** @return array<string,string> */
    public function heroCopy(string $key): array
    {
        $copy = $this->part($this->interface, 'hero_copy')[$key] ?? null;
        if (!is_array($copy)) throw new \RuntimeException('Presentation configuration is missing the hero copy: ' . $key);
        $result = [];
        foreach ($copy as $name => $value) $result[(string)$name] = (string)$value;
        return $result;
    }

    /** @return array<string,string> */
    public function workshopCopy(): array
    {
        if (isset($this->memo['workshop_copy'])) return $this->memo['workshop_copy'];
        $result = [];
        foreach ($this->part($this->interface, 'workshop_copy') as $name => $value) $result[(string)$name] = (string)$value;
        return $this->memo['workshop_copy'] = $result;
    }

    /** @return array{0:int,1:int} */
    public function logoDefaultSize(): array
    {
        if (isset($this->memo['logo_default_size'])) return $this->memo['logo_default_size'];
        $size = $this->part($this->interface, 'logo_default_size');
        return $this->memo['logo_default_size'] = [(int)($size[0] ?? 0), (int)($size[1] ?? 0)];
    }
}

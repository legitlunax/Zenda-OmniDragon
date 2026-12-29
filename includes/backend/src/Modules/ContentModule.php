<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Localization\Catalog;
use WebEngine\Backend\PublicSite\Content;
use WebEngine\Backend\PublicSite\Copy;
use WebEngine\Backend\PublicSite\Dataset;

/**
 * Read-only access to the public content dataset.
 *
 * Everything the public pages display is served from `public-content.json` plus
 * the administrator overrides stored in the website configuration, so a client
 * can render the same data the server renders without duplicating any value.
 */
final class ContentModule implements ModuleInterface
{
    public function manifest(): array
    {
        return [
            'id' => 'content',
            'name' => 'Public content',
            'version' => '1.0.0',
            'api_version' => 1,
            'required' => false,
            'depends' => ['system'],
            'description' => 'Server information tables, game systems, VIP progression, homepage cards and footer links.',
        ];
    }

    public function register(Kernel $k): void
    {
        $r = $k->router();

        $r->add('GET', '/content', static function (Request $request) use ($k): Response {
            $content = $k->services()->get('public.content');
            $settings = $content->settings();
            return Response::data([
                'settings' => array_diff_key($settings, array_flip(['commands', 'maps', 'mixes', 'vip', 'systems', 'footer', 'promotions'])),
                'links' => Content::links(),
                'cards' => Content::cardDefinitions(),
                'promotion_areas' => Content::promotionAreas(),
                'tables' => array_map(static function (array $definition): array {
                    $columns = [];
                    foreach ($definition[1] as $key => $column) $columns[$key] = ['label' => $column[0], 'type' => $column[1]];
                    return ['label' => $definition[0], 'columns' => $columns];
                }, Content::tables()),
            ]);
        });

        $r->add('GET', '/content/view', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $homepage = isset($request->query['homepage']) && $request->query['homepage'] !== '' && $request->query['homepage'] !== '0';
            return Response::data($k->services()->get('public.content')->read($locale, $homepage));
        });

        $r->add('GET', '/content/commands', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $descriptions = Copy::get('command-descriptions', $locale);
            $rows = [];
            foreach ($k->services()->get('public.content')->settings()['commands'] as $index => $command) {
                $rows[] = [
                    'command' => (string)($command['command'] ?? ''),
                    'description' => (string)($command[$locale] ?? $descriptions[$index] ?? ''),
                ];
            }
            return Response::data(['commands' => $rows]);
        });

        $r->add('GET', '/content/maps', static function () use ($k): Response {
            $rows = [];
            foreach ($k->services()->get('public.content')->settings()['maps'] as $map) {
                $rows[] = ['name' => (string)($map['name'] ?? ''), 'level' => (int)($map['level'] ?? 0), 'zen' => (int)($map['zen'] ?? 0)];
            }
            return Response::data(['maps' => $rows]);
        });

        $r->add('GET', '/content/mixes', static function () use ($k): Response {
            $icons = [];
            foreach (Dataset::instance()->mixes() as $mix) $icons[$mix['name']] = $mix['icon'];
            $groups = Dataset::instance()->mixGroups();
            $rows = [];
            foreach ($k->services()->get('public.content')->settings()['mixes'] as $mix) {
                $name = (string)($mix['name'] ?? '');
                $group = (string)($mix['group'] ?? '');
                $rows[] = [
                    'name' => $name,
                    'rate' => (int)($mix['rate'] ?? 0),
                    'group' => $group,
                    'icon' => $icons[$name] ?? 'fa-hammer',
                    'group_icon' => $groups[$group][0] ?? 'fa-gears',
                    'group_tone' => $groups[$group][1] ?? 'amber',
                ];
            }
            return Response::data(['mixes' => $rows]);
        });

        $r->add('GET', '/content/systems', static function () use ($k): Response {
            $icons = [];
            foreach (Dataset::instance()->systems() as $system) $icons[$system['name']] = $system['icon'];
            $rows = [];
            foreach ($k->services()->get('public.content')->settings()['systems'] as $system) {
                $name = (string)($system['name'] ?? '');
                $rows[] = ['name' => $name, 'enabled' => (bool)($system['enabled'] ?? false), 'icon' => $icons[$name] ?? 'fa-gears'];
            }
            return Response::data(['systems' => $rows]);
        });

        $r->add('GET', '/content/vip', static function () use ($k): Response {
            $rows = [];
            foreach ($k->services()->get('public.content')->settings()['vip'] as $tier) {
                $rows[] = [
                    'name' => (string)($tier['name'] ?? ''),
                    'exp' => (string)($tier['exp'] ?? ''),
                    'drop' => (string)($tier['drop'] ?? ''),
                    'zen' => (string)($tier['zen'] ?? ''),
                ];
            }
            return Response::data(['vip' => $rows]);
        });

        $r->add('GET', '/content/footer', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $view = $k->services()->get('public.content')->read($locale, false);
            return Response::data(['footer' => $view['footer'], 'copy' => $view['copy']['footer'] ?? []]);
        });

        $r->add('GET', '/content/cards', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $view = $k->services()->get('public.content')->read($locale, false);
            return Response::data(['cards' => $view['cards'], 'copy' => $view['copy']['systems'] ?? []]);
        });
    }

    /** Resolves the requested locale and rejects unknown ones. */
    private static function locale(Request $request): string
    {
        $locale = isset($request->query['locale']) && is_string($request->query['locale']) ? strtolower(trim($request->query['locale'])) : 'en';
        if (!isset(Catalog::locales()[$locale])) throw new Exception(422, 'Unknown locale.');
        return $locale;
    }
}
<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Localization\Catalog;
use WebEngine\Backend\PublicSite\Palettes;
use WebEngine\Backend\PublicSite\Presentation;

/**
 * Read-only access to the site shell: navigation, colour schemes and the
 * presentation registry that drives the public template.
 */
final class SiteModule implements ModuleInterface
{
    public function manifest(): array
    {
        return [
            'id' => 'site',
            'name' => 'Site shell',
            'version' => '1.0.0',
            'api_version' => 1,
            'required' => false,
            'depends' => ['system'],
            'description' => 'Navigation structure, colour schemes and the presentation registry used by the public template.',
        ];
    }

    public function register(Kernel $k): void
    {
        $r = $k->router();

        $r->add('GET', '/site/navigation', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $presentation = Presentation::instance($k->root());
            $phrases = Catalog::runtime()->group('legacy', $locale);
            $navbar = [];
            foreach ($k->config()->json('navbar', []) as $element) {
                if (!is_array($element) || empty($element['active'])) continue;
                $navbar[] = [
                    'phrase' => (string)($element['phrase'] ?? ''),
                    'title' => (string)($phrases[$element['phrase'] ?? ''] ?? 'Unk_phrase'),
                    'icon' => (string)($element['icon'] ?? ''),
                    'type' => (string)($element['type'] ?? 'internal'),
                    'link' => (string)($element['link'] ?? ''),
                    'visibility' => (string)($element['visibility'] ?? 'always'),
                    'newtab' => (bool)($element['newtab'] ?? false),
                    'order' => (int)($element['order'] ?? 0),
                ];
            }
            return Response::data([
                'navbar' => $navbar,
                'journey' => [
                    'guest' => $presentation->journeySteps(false),
                    'member' => $presentation->journeySteps(true),
                ],
                'hub_sections' => $presentation->hubSections(),
                'ticker_tones' => $presentation->tickerTones(),
                'account_routes' => $presentation->accountRoutes(),
                'account_actions' => $presentation->accountActions(),
                'usercp_modules' => $presentation->usercpModuleIcons(),
                'usercp_module_order' => $presentation->usercpModuleOrder(),
            ]);
        });

        $r->add('GET', '/site/palettes', static function (Request $request) use ($k): Response {
            $locale = self::locale($request);
            $palettes = Palettes::all($k->root());
            foreach ($palettes as &$palette) {
                $palette['label'] = (string)($palette['labels'][$locale] ?? $palette['labels']['en'] ?? $palette['id']);
            }
            unset($palette);
            $site = $k->config()->legacy();
            return Response::data([
                'palettes' => $palettes,
                'selected' => Palettes::selected($site['template_color_scheme'] ?? null, $palettes),
            ]);
        });

        $r->add('GET', '/site/config', static function (Request $request) use ($k): Response {
            $presentation = Presentation::instance($k->root());
            $site = $k->config()->legacy();
            $commerce = $presentation->commerce();
            $market = $presentation->market();
            return Response::data([
                'template' => (string)($site['website_template'] ?? 'default'),
                'server_name' => (string)($site['server_name'] ?? ''),
                'season' => (string)($site['server_info_season'] ?? ''),
                'experience' => (string)($site['server_info_exp'] ?? ''),
                'drop' => (string)($site['server_info_drop'] ?? ''),
                'maximum_online' => (int)($site['maximum_online'] ?? 0),
                'full_width_pages' => $presentation->fullWidthPages(),
                'route_stylesheets' => $presentation->routeStylesheets(),
                'home_stylesheets' => $presentation->homeStylesheets(),
                'footer_icons' => $presentation->footerIcons(),
                'event_category_icons' => $presentation->eventCategoryIcons(),
                'info_tabs' => $presentation->infoTabs(),
                'download_sections' => $presentation->downloadSections(),
                'logo_default_size' => $presentation->logoDefaultSize(),
                'commerce' => [
                    'gateway_icons' => $commerce['gateway_icons'] ?? [],
                    'coin_icons' => $commerce['coin_icons'] ?? [],
                    'vip_names' => $commerce['vip_names'] ?? [],
                    'vote_tabs' => $commerce['vote_tabs'] ?? [],
                ],
                'market' => [
                    'tabs' => $market['tabs'] ?? [],
                    'stat_labels' => $market['stat_labels'] ?? [],
                ],
            ]);
        });

        $r->add('GET', '/site/hero', static function (Request $request) use ($k): Response {
            $presentation = Presentation::instance($k->root());
            $sections = [];
            foreach (['workshop', 'webshop', 'warehouse'] as $key) $sections[$key] = $presentation->heroCopy($key);
            return Response::data(['hero' => $sections, 'workshop' => $presentation->workshopCopy()]);
        });
    }

    private static function locale(Request $request): string
    {
        $locale = isset($request->query['locale']) && is_string($request->query['locale']) ? strtolower(trim($request->query['locale'])) : 'en';
        if (!isset(Catalog::locales()[$locale])) throw new Exception(422, 'Unknown locale.');
        return $locale;
    }
}
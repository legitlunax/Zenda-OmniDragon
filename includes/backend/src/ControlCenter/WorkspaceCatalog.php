<?php
declare(strict_types=1);
namespace WebEngine\Backend\ControlCenter;

use WebEngine\Backend\Security\AdminPolicy;

/** Explicit administration workspaces, not automatic Family registration or API exposure. */
final class WorkspaceCatalog
{
    private string $moduleDirectory;
    public function __construct(string $moduleDirectory) { $this->moduleDirectory = rtrim($moduleDirectory, '/\\'); }
    /** Task navigation only; never a second Family registry or an executable route resolver. */
    public function navigation(array $admins, string $username): array
    {
        $definitions = [
            'overview'=>['Overview','Authorized workspace directory and existing operational summary.'],
            'players'=>['Players','Accounts, characters, restrictions and account policies.'],
            'website'=>['Website','Publishing, public presentation and languages.'],
            'game'=>['Game Services','Character services, guild panel, siege and events.'],
            'community'=>['Community','Rewards, social channels, gift codes and lottery.'],
            'commerce'=>['Commerce','Catalogs, stores, markets, currencies and membership.'],
            'support'=>['Support','Tickets and contact settings.'],
            'system'=>['System','Platform configuration, maintenance and extensions.'],
        ];
        // Stable page identity is independent of module ID, query parameters and menu label.
        // These links point to existing owners; they never rewrite an in-flight POST.
        $pages = [
            ['overview.directory','overview','Workspace directory','control_center',[]],
            ['overview.operations','overview','Operational overview','home',[]],
            ['system.architecture-audit','system','Architecture & Code Quality Audit','architecture_audit',[]],
            ['players.accounts','players','Zenda Editor','players',[]],
            ['players.online','players','Online accounts','players',['view'=>'online']],
            ['players.new','players','New registrations','newregistrations',[]],
            ['players.bans','players','Account restrictions','players',['view'=>'bans'],'searchban'],
            ['players.ip','players','IP restrictions','players',['view'=>'ipblocks'],'blockedips'],
            ['players.policies','players','Account service policies','modules_manager',['config'=>'login'],'login'],
            ['website.general','website','General settings','website_settings',[]],
            ['website.branding','website','Branding','website_branding',[]],
            ['website.news','website','News','managenews',[]],
            ['website.content','website','Public content','publiccontent',[]],
            ['website.downloads','website','Downloads','modules_manager',['config'=>'downloads'],'downloads'],
            ['website.navigation','website','Navigation & menus','navbar',[]],
            ['website.profiles','website','Public profiles','modules_manager',['config'=>'profiles'],'profiles'],
            ['website.rankings','website','Rankings','rankings_manager',[]],
            ['website.fame','website','Hall of Fame','modules_manager',['config'=>'halloffame'],'halloffame'],
            ['website.honor','website','Hall of Honor','modules_manager',['config'=>'hallofhonor'],'hallofhonor'],
            ['website.languages','website','Languages','phrases',[]],
            ['game.character','game','Character services','character',[]],
            ['game.siege','game','Castle Siege','modules_manager',['config'=>'castlesiege'],'castlesiege'],
            ['game.guilds','game','Guild panel','guilds',[]],
            ['game.events','game','Events calendar','events',[]],
            ['community.voting','community','Community rewards','voteshop',[]],
            ['community.social','community','Social sharing','socialshares',[]],
            ['community.discord','community','Discord linking','discordlink',[]],
            ['community.codes','community','Gift codes','giftcodes',[]],
            ['community.lottery','community','Lottery','lottery',[]],
            ['commerce.operations','commerce','Catalog, workshop and delivery','backend_commerce',[]],
            ['commerce.webshop','commerce','Webshop','webshop',[]],
            ['commerce.battlepass','commerce','BattlePass','battlepass',[]],
            ['commerce.vip-store','commerce','VIP Store and payment providers','vipshop',[]],
            ['commerce.characters','commerce','Character marketplace','marketchar',[]],
            ['commerce.currencies','commerce','Currencies','creditsconfigs',[]],
            ['commerce.vip','commerce','VIP definitions','vipconfigs',[]],
            ['support.tickets','support','Tickets','supporttickets',[]],
            ['support.contact','support','Contact settings','modules_manager',['config'=>'contact'],'contact'],
            ['system.architecture','system','Architecture and status','backend',['tab'=>'overview']],
            ['system.staff','system','Staff access','admincp_access',[]],
            ['system.profiles','system','Server profiles','backend',['tab'=>'server-mode']],
            ['system.connections','system','Connections','connection_settings',[]],
            ['system.mappings','system','Data and mappings','backend',['tab'=>'omniversal']],
            ['system.diagnostics','system','Database diagnostics','backend',['tab'=>'compatibility']],
            ['system.api','system','API policy','backend',['tab'=>'api']],
            ['system.cache','system','Cache','cachemanager',[]],
            ['system.tasks','system','Automatic tasks','cronmanager',[]],
            ['system.email','system','Email delivery','emaildelivery',[]],
            ['system.modules','system','OmniDragon Family','modules_manager',[]],
            ['system.availability','system','Backend member availability','backend',['tab'=>'modules']],
            ['system.plugins','system','Legacy plugins','plugins',[]],
        ];
        $result = [];
        foreach ($definitions as $id=>[$label,$description]) $result[$id] = ['id'=>$id,'label'=>$label,'description'=>$description,'pages'=>[]];
        foreach ($pages as $page) {
            [$id,$workspace,$label,$module,$query] = $page;
            if (!AdminPolicy::allows($admins,$username,$module,'GET')) continue;
            if ($module !== 'control_center' && !is_file($this->moduleDirectory.'/'.$module.'.php')) continue;
            // Directory permission never grants the selected configuration editor's permission.
            if (isset($page[5]) && (!AdminPolicy::allows($admins,$username,$page[5],'GET') || ($module !== 'players' && !is_file($this->moduleDirectory.'/mconfig/'.$page[5].'.php')))) continue;
            // The bare legacy Family directory currently rejects non-owners; don't link a denied page.
            if ($id === 'system.modules' && !AdminPolicy::isOwner($admins,$username)) continue;
            $result[$workspace]['pages'][] = ['id'=>$id,'label'=>$label,'module'=>$module,'query'=>$query,'implementation'=>$module==='control_center'?'native':'legacy_adapter'];
        }
        return array_values(array_filter($result, static function(array $workspace): bool { return count($workspace['pages']) > 0; }));
    }
    /** Presentation ownership only. Never authorizes, includes or redirects the incoming route. */
    public function active(array $admins, string $username, string $module, array $query = []): ?array
    {
        if (!AdminPolicy::allows($admins, $username, $module, 'GET')) return null;
        if ($module !== 'control_center' && !is_file($this->moduleDirectory.'/'.$module.'.php')) return null;
        $navigation = $this->navigation($admins, $username);
        $pageId = null;
        // Source-reviewed compatibility entry points, not a general route/Family registry.
        $aliases = [
            'usercp'=>'website.navigation',
            'accountservices'=>'players.policies',
            'addnews'=>'website.news', 'editnews'=>'website.news',
            'addnewstranslation'=>'website.news', 'editnewstranslation'=>'website.news',
            'newrankings_manager'=>'website.rankings', 'commerce_core'=>'commerce.operations',
        ];
        // Explicit wrapper dependencies and selected-editor authority, reviewed in modules_manager.php.
        $wrapper = null;
        if (in_array($module, ['modules_manager','accountservices'], true)) {
            $config = $query['config'] ?? '';
            if (!is_string($config)) return null;
            $wrappers = [
                'news'=>['website.news','newssettings','mconfig/news.php',true],
                'email'=>['system.email','emaildelivery','mconfig/email.php',true],
                'vipshop'=>['commerce.vip-store','vipshop',null,false],
                'commerce_core'=>['commerce.operations','commerce_core',null,false],
            ];
            if ($module === 'accountservices') unset($wrappers['commerce_core']);
            if (isset($wrappers[$config])) $wrapper = $wrappers[$config];
            elseif ($module === 'accountservices' && $config !== '' && !in_array($config,['login','register','forgotpassword','myaccount','myemail','mypassword','contact'],true)) return null;
            if(in_array($config,['login','register','forgotpassword','myaccount','myemail','mypassword'],true)){
                if(!AdminPolicy::allows($admins,$username,$config,'GET')||!is_file($this->moduleDirectory.'/mconfig/'.$config.'.php'))return null;
                $pageId='players.policies';
            }
            if($module==='accountservices'&&$config==='contact'){
                if(!AdminPolicy::allows($admins,$username,'contact','GET')||!is_file($this->moduleDirectory.'/mconfig/contact.php'))return null;
                $aliases['accountservices']='support.contact';
            }
        } elseif ($module === 'newssettings') {
            $wrapper = ['website.news','newssettings','mconfig/news.php',true];
        }
        if ($wrapper !== null) {
            [$pageId,$permission,$dependency,$ownerOnly] = $wrapper;
            if ($ownerOnly && !AdminPolicy::isOwner($admins,$username)) return null;
            if (!AdminPolicy::allows($admins,$username,$permission,'GET') || !is_file($this->moduleDirectory.'/'.$permission.'.php')) return null;
            if ($dependency !== null && !is_file($this->moduleDirectory.'/'.$dependency)) return null;
        }
        if ($module === 'control_center') {
            $selection = $this->selection($navigation, $query);
            if ($selection['workspace'] !== '') return ['workspace'=>$selection['workspace'], 'workspace_label'=>$selection['workspace_label'], 'page'=>null];
            $pageId = 'overview.directory';
        } elseif ($wrapper !== null) {
            // The checked wrapper supplies its canonical page ID; never execute its handler.
        } elseif (isset($aliases[$module])) {
            $pageId = $aliases[$module];
        } elseif ($pageId !== null) {
            // Selected account policy already resolved against its own permission.
        } else {
            // Match only catalog-owned selectors. Detail IDs/search text never enter a link.
            $selectors = $module === 'players' ? ['view'] : ($module === 'modules_manager' ? ['config'] : ($module === 'backend' ? ['tab'] : []));
            foreach ($selectors as $key) if (isset($query[$key]) && !is_string($query[$key])) return null;
            if ($module === 'backend' && !isset($query['tab'])) $query['tab'] = 'omniversal';
            foreach ($navigation as $group) foreach ($group['pages'] as $page) {
                if ($page['module'] !== $module) continue;
                foreach ($selectors as $key) if (($query[$key] ?? '') !== ($page['query'][$key] ?? '')) continue 2;
                $pageId = $page['id'];
                break 2;
            }
        }
        foreach ($navigation as $group) foreach ($group['pages'] as $page) {
            if ($page['id'] === $pageId) return ['workspace'=>$group['id'], 'workspace_label'=>$group['label'], 'page'=>$page];
        }
        return null;
    }
    /** Read-only directory selection. Input never becomes a handler, file path or permission. */
    public function selection(array $navigation, array $query): array
    {
        $workspace = $query['workspace'] ?? '';
        $search = $query['q'] ?? '';
        $view = $query['view'] ?? '';
        if (!is_string($workspace) || !is_string($search) || !is_string($view) || strlen($workspace) > 32 || strlen($search) > 120 || strlen($view) > 32 || preg_match('/[\x00-\x1f\x7f]/', $search) || ($view !== '' && !in_array($view, ['directory', 'overview'], true))) {
            throw new \WebEngine\Backend\Http\Exception(400, 'Choose a valid workspace, view and a search of at most 120 bytes.');
        }
        $search = trim($search);
        $label = 'Overview';
        if ($workspace !== '') {
            $matches = array_values(array_filter($navigation, static function(array $group) use ($workspace): bool { return $group['id'] === $workspace; }));
            if (!$matches) throw new \WebEngine\Backend\Http\Exception(404, 'This workspace is not available.');
            $navigation = $matches;
            $label = $matches[0]['label'];
        }
        if ($search !== '') {
            foreach ($navigation as &$group) {
                $group['pages'] = array_values(array_filter($group['pages'], static function(array $page) use ($search, $group): bool {
                    return stripos($group['label'].' '.$page['label'].' '.$page['id'].' '.$page['module'], $search) !== false;
                }));
            }
            unset($group);
            $navigation = array_values(array_filter($navigation, static function(array $group): bool { return count($group['pages']) > 0; }));
        }
        return ['navigation'=>$navigation, 'workspace'=>$workspace, 'workspace_label'=>$label, 'search'=>$search, 'view'=>$view === '' ? 'directory' : $view];
    }
    public function available(array $admins, string $username): array
    {
        $workspaces = [
            ['control_center','Control Center','Native administration landing and migration boundaries.','control_center','native'],
            ['home','Legacy overview','Existing operational dashboard and database-backed statistics.','administration','legacy_adapter'],
            ['backend','Omniversal SDK','Data, connections, mappings and guarded API policy.','sdk','legacy_adapter'],
            ['backend_commerce','Commerce','Catalogs, recipes, currencies and guarded operations.','commerce','legacy_adapter'],
            ['modules_manager','OmniDragon Family','Legacy feature configuration; not a complete registered member roster.','family','legacy_adapter'],
            ['players','Player manager','Existing account and character administration.','players','legacy_adapter'],
            ['managenews','News','Existing publishing workflows.','publishing','legacy_adapter'],
            ['website_settings','Website','Existing website configuration.','website','legacy_adapter'],
            ['supporttickets','Support','Existing ticket administration.','support','legacy_adapter'],
            ['admincp_access','Staff access','Existing staff and role administration.','security','legacy_adapter'],
        ];
        $available = [];
        foreach ($workspaces as [$id,$name,$description,$domain,$implementation]) {
            if (!AdminPolicy::allows($admins, $username, $id, 'GET')) continue;
            if ($implementation !== 'native' && !is_file($this->moduleDirectory.'/'.$id.'.php')) continue;
            $available[] = ['id'=>$id, 'name'=>$name, 'description'=>$description, 'domain'=>$domain, 'implementation'=>$implementation];
        }
        return $available;
    }
}